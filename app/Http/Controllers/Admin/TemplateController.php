<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreTemplateRequest;
use App\Models\PageTemplate;
use App\Services\AuditService;
use App\Support\PageDocument;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;
use Illuminate\View\View;

final class TemplateController extends Controller
{
    public function __construct(private AuditService $audit) {}

    public function index(): View
    {
        return view('admin.templates.index', [
            'templates' => PageTemplate::query()->orderBy('sort_order')->get(),
        ]);
    }

    public function create(): View
    {
        return view('admin.templates.create', [
            'document' => PageDocument::empty(),
        ]);
    }

    public function store(StoreTemplateRequest $request): RedirectResponse
    {
        $document = PageDocument::normalize($request->input('document'));
        $name = (string) $request->input('name');

        $template = PageTemplate::create([
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(4)),
            'name' => $name,
            'description' => $request->input('description'),
            'category' => $request->input('category'),
            'document' => $document,
            'is_system' => false,
            'is_active' => true,
            'created_by' => $request->user()?->id,
            'sort_order' => (int) $request->input('sort_order', 0),
        ]);

        $this->audit->log('template.created', PageTemplate::class, $template->id, 'Создан шаблон '.$template->name);

        return redirect()->route('admin.templates.edit', $template)->with('status', 'Шаблон создан.');
    }

    public function edit(PageTemplate $template): View
    {
        return view('admin.templates.edit', [
            'template' => $template,
            'document' => PageDocument::normalize($template->document),
        ]);
    }

    public function update(StoreTemplateRequest $request, PageTemplate $template): RedirectResponse
    {
        $template->name = $request->input('name');
        $template->description = $request->input('description');
        $template->category = $request->input('category');
        $template->document = PageDocument::normalize($request->input('document'));
        $template->sort_order = (int) $request->input('sort_order', 0);
        $template->save();

        $this->audit->log('template.updated', PageTemplate::class, $template->id, 'Обновлён шаблон '.$template->name);

        return back()->with('status', 'Шаблон обновлён.');
    }

    public function destroy(PageTemplate $template): RedirectResponse
    {
        if ($template->is_system) {
            return back()->with('error', 'Системный шаблон нельзя удалить.');
        }

        $this->audit->log('template.deleted', PageTemplate::class, $template->id, 'Удалён шаблон '.$template->name);
        $template->delete();

        return redirect()->route('admin.templates.index')->with('status', 'Шаблон удалён.');
    }
}
