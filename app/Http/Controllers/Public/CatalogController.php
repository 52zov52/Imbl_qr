<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Page;
use App\Models\Tag;
use App\PageStatus;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class CatalogController extends Controller
{
    public function index(Request $request): View
    {
        $query = trim(strip_tags((string) $request->input('q')));
        $categorySlug = trim((string) $request->input('category'));
        $tagSlug = trim((string) $request->input('tag'));

        $category = $categorySlug !== ''
            ? Category::query()->where('slug', $categorySlug)->first()
            : null;
        $tag = $tagSlug !== ''
            ? Tag::query()->where('slug', $tagSlug)->first()
            : null;

        $pages = Page::query()
            ->catalogVisible()
            ->with(['categories:id,name,slug,color', 'tags:id,name,slug', 'qrCode:id,page_id,token'])
            ->when($query !== '', function ($builder) use ($query): void {
                $builder->where(function ($nested) use ($query): void {
                    $nested->where('title', 'like', '%'.$query.'%')
                        ->orWhere('description', 'like', '%'.$query.'%');
                });
            })
            ->when($category !== null, function ($builder) use ($category): void {
                $builder->whereHas('categories', fn ($nested) => $nested->where('categories.id', $category->id));
            })
            ->when($tag !== null, function ($builder) use ($tag): void {
                $builder->whereHas('tags', fn ($nested) => $nested->where('tags.id', $tag->id));
            })
            ->latest('published_at')
            ->paginate(12)
            ->withQueryString();

        $categories = Category::query()
            ->withCount(['pages' => function ($builder): void {
                $builder->where('status', PageStatus::Published->value)->where('is_demo', false);
            }])
            ->orderBy('sort_order')
            ->get();

        return view('public.catalog', [
            'pages' => $pages,
            'categories' => $categories,
            'tags' => Tag::query()->orderBy('name')->get(),
            'filters' => ['q' => $query, 'category' => $categorySlug, 'tag' => $tagSlug],
            'category' => $category,
            'tag' => $tag,
        ]);
    }
}
