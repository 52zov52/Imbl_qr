<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StorePageRequest;
use App\Http\Requests\UpdatePageRequest;
use App\Models\Category;
use App\Models\Page;
use App\Models\PageTemplate;
use App\Models\PageVersion;
use App\Models\Tag;
use App\PageStatus;
use App\Services\AuditService;
use App\Services\PageService;
use App\Support\PageDocument;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class PageController extends Controller
{
    use AuthorizesRequests;

    public function __construct(
        private PageService $pageService,
        private AuditService $audit,
    ) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', Page::class);

        $query = trim((string) $request->input('q'));
        $status = (string) $request->input('status');

        $pages = Page::query()
            ->with(['creator:id,name,display_name', 'qrCode:id,page_id,token'])
            ->when($query !== '', function ($builder) use ($query): void {
                $builder->where(function ($nested) use ($query): void {
                    $nested->where('title', 'like', '%'.$query.'%')
                        ->orWhere('public_id', 'like', '%'.$query.'%')
                        ->orWhere('description', 'like', '%'.$query.'%');
                });
            })
            ->when($status !== '' && PageStatus::tryFrom($status) !== null, function ($builder) use ($status): void {
                $builder->where('status', $status);
            })
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('admin.pages.index', [
            'pages' => $pages,
            'filters' => ['q' => $query, 'status' => $status],
        ]);
    }

    public function create(): View
    {
        $this->authorize('create', Page::class);

        return view('admin.pages.create', [
            'templates' => PageTemplate::query()->where('is_active', true)->orderBy('sort_order')->get(),
        ]);
    }

    public function store(StorePageRequest $request): RedirectResponse
    {
        $this->authorize('create', Page::class);

        $template = null;
        if ($request->filled('template_id')) {
            $template = PageTemplate::query()
                ->where('is_active', true)
                ->findOrFail((int) $request->input('template_id'));
        }

        $title = (string) $request->input('title');
        $description = (string) ($request->input('description') ?? '');
        $document = $template !== null
            ? PageDocument::normalize($template->document)
            : PageDocument::empty((string) $request->input('editor_mode', 'sections'), $title);

        $document['title'] = $title;
        $document['seo']['title'] = $title;
        $document['seo']['description'] = $description;

        $page = $this->pageService->create([
            'title' => $title,
            'description' => $description,
            'editor_mode' => $document['mode'],
            'template_id' => $template?->id,
            'document' => $document,
            'is_demo' => $request->boolean('is_demo'),
        ], $request->user());

        return redirect()->route('admin.pages.editor', $page)->with('status', 'Страница создана. Откройте редактор, чтобы добавить содержимое.');
    }

    public function edit(Page $page): View
    {
        $this->authorize('view', $page);

        return view('admin.pages.edit', [
            'page' => $page,
            'versions' => $page->versions()->with('author:id,name,display_name')->latest()->limit(30)->get(),
            'categories' => Category::query()->orderBy('sort_order')->get(),
            'tags' => Tag::query()->orderBy('name')->get(),
            'document' => PageDocument::normalize($page->draft_document),
            'editingLock' => $page->editingLock()->first(),
        ]);
    }

    public function update(UpdatePageRequest $request, Page $page): RedirectResponse
    {
        $this->authorize('update', $page);

        $document = PageDocument::normalize($page->draft_document);
        if ($request->filled('title')) {
            $document['title'] = (string) $request->input('title');
            $page->title = (string) $request->input('title');
        }

        $page->description = $request->input('description');
        $page->is_demo = $request->boolean('is_demo');
        $page->indexable = $request->boolean('indexable', true);
        $page->draft_document = $document;
        $page->updated_by = $request->user()?->id;
        $page->save();

        if ($request->has('categories')) {
            $page->categories()->sync($request->input('categories', []));
        }
        if ($request->has('tags')) {
            $page->tags()->sync($request->input('tags', []));
        }

        $this->audit->log('page.updated', Page::class, $page->id, 'Обновлены настройки страницы «'.$page->title.'»');

        return back()->with('status', 'Настройки сохранены.');
    }

    public function editor(Page $page): View
    {
        $this->authorize('view', $page);

        return view('admin.pages.editor', [
            'page' => $page,
            'document' => PageDocument::normalize($page->draft_document),
            'version' => $page->current_version_id
                ? PageVersion::query()->find($page->current_version_id)
                : null,
        ]);
    }

    public function preview(Page $page): View
    {
        $this->authorize('view', $page);

        $document = PageDocument::normalize($page->draft_document);
        $previewPage = $page->replicate();
        $previewPage->title = $document['title'] ?: $page->title;
        $previewPage->public_id = $page->public_id;

        return view('public.page', [
            'page' => $previewPage,
            'document' => $document,
            'relatedPages' => collect(),
            'isPreview' => true,
        ]);
    }

    public function publish(Request $request, Page $page): RedirectResponse
    {
        $this->authorize('update', $page);
        $this->authorize('publish', $page);

        $lock = $page->editingLock()->first();
        $sessionToken = (string) $request->input('session_token', '');
        if ($lock !== null
            && ! $lock->isExpired()
            && ($lock->user_id !== $request->user()?->id || $lock->session_token !== $sessionToken)) {
            return back()->with('error', 'Страницу редактирует другой администратор. Публикация заблокирована, пока блокировка не снята.');
        }

        $this->pageService->publish($page, $request->user());

        return redirect()->route('admin.pages.edit', $page)->with('status', 'Страница опубликована.');
    }

    public function changeStatus(Request $request, Page $page): RedirectResponse
    {
        $this->authorize('update', $page);

        $status = PageStatus::tryFrom((string) $request->input('status'));
        if ($status === null) {
            return back()->with('error', 'Неизвестный статус.');
        }
        if ($status === PageStatus::Published) {
            return back()->with('error', 'Перевод в «Опубликована» выполняется только кнопкой публикации.');
        }

        $this->pageService->changeStatus($page, $status, $request->user());

        return back()->with('status', 'Статус обновлён: '.$status->label());
    }

    public function restoreVersion(Request $request, Page $page, PageVersion $version): RedirectResponse
    {
        $this->authorize('update', $page);

        if ($version->page_id !== $page->id) {
            abort(404);
        }

        $this->pageService->restoreVersion($page, $version, $request->user());

        return redirect()->route('admin.pages.editor', $page)->with('status', 'Версия #'.$version->number.' восстановлена в черновик.');
    }

    public function duplicate(Request $request, Page $page): RedirectResponse
    {
        $this->authorize('duplicate', $page);

        $copy = $this->pageService->duplicate($page, $request->user());

        return redirect()->route('admin.pages.editor', $copy)->with('status', 'Создана копия страницы.');
    }

    public function destroy(Request $request, Page $page): RedirectResponse
    {
        $this->authorize('delete', $page);

        $this->pageService->softDelete($page, $request->user());

        return redirect()->route('admin.pages.index')->with('status', 'Страница перемещена в корзину.');
    }

    public function restoreDeleted(Request $request, int $page): RedirectResponse
    {
        $model = Page::withTrashed()->findOrFail($page);
        $this->authorize('restore', $model);

        $this->pageService->restore($model, $request->user());

        return back()->with('status', 'Страница восстановлена.');
    }
}
