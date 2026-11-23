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
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class PageController extends Controller
{
    public function __construct(
        private PageService $pageService,
        private AuditService $audit,
    ) {}

    public function index(Request $request): View
    {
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
        return view('admin.pages.create', [
            'templates' => PageTemplate::query()->where('is_active', true)->orderBy('sort_order')->get(),
        ]);
    }

    public function store(StorePageRequest $request): RedirectResponse
    {
        $template = null;
        if ($request->filled('template_id')) {
            $template = PageTemplate::query()->find((int) $request->input('template_id'));
        }

        $document = $template?->document ?? PageDocument::empty(
            (string) $request->input('editor_mode', 'sections'),
            (string) $request->input('title'),
        );
        if (is_array($document) && isset($document['title'])) {
            $document['title'] = (string) $request->input('title');
        }

        $page = $this->pageService->create([
            'title' => $request->input('title'),
            'description' => $request->input('description'),
            'editor_mode' => $request->input('editor_mode'),
            'template_id' => $template?->id,
            'document' => $document,
            'is_demo' => $request->boolean('is_demo'),
        ], $request->user());

        return redirect()->route('admin.pages.editor', $page)->with('status', 'Страница создана. Откройте редактор, чтобы добавить содержимое.');
    }

    public function edit(Page $page): View
    {
        return view('admin.pages.edit', [
            'page' => $page,
            'versions' => $page->versions()->with('author:id,name,display_name')->latest()->limit(30)->get(),
            'categories' => Category::query()->orderBy('sort_order')->get(),
            'tags' => Tag::query()->orderBy('name')->get(),
            'document' => PageDocument::normalize($page->draft_document),
        ]);
    }

    public function update(UpdatePageRequest $request, Page $page): RedirectResponse
    {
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

    public function publish(Page $page): RedirectResponse
    {
        $this->pageService->publish($page, request()->user());

        return redirect()->route('admin.pages.edit', $page)->with('status', 'Страница опубликована.');
    }

    public function changeStatus(Page $page): RedirectResponse
    {
        $status = PageStatus::tryFrom((string) request()->input('status'));
        if ($status === null) {
            return back()->with('error', 'Неизвестный статус.');
        }

        $this->pageService->changeStatus($page, $status, request()->user());

        return back()->with('status', 'Статус обновлён: '.$status->label());
    }

    public function restoreVersion(Page $page, PageVersion $version): RedirectResponse
    {
        if ($version->page_id !== $page->id) {
            abort(404);
        }

        $this->pageService->restoreVersion($page, $version, request()->user());

        return redirect()->route('admin.pages.editor', $page)->with('status', 'Версия #'.$version->number.' восстановлена в черновик.');
    }

    public function duplicate(Page $page): RedirectResponse
    {
        $copy = $this->pageService->duplicate($page, request()->user());

        return redirect()->route('admin.pages.editor', $copy)->with('status', 'Создана копия страницы.');
    }

    public function destroy(Page $page): RedirectResponse
    {
        $this->pageService->softDelete($page, request()->user());

        return redirect()->route('admin.pages.index')->with('status', 'Страница перемещена в корзину.');
    }

    public function restoreDeleted(int $page): RedirectResponse
    {
        $model = Page::withTrashed()->findOrFail($page);
        $this->pageService->restore($model, request()->user());

        return back()->with('status', 'Страница восстановлена.');
    }
}
