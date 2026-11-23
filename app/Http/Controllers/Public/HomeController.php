<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Page;
use App\PageStatus;
use Illuminate\View\View;

final class HomeController extends Controller
{
    public function index(): View
    {
        $featuredPages = Page::query()
            ->catalogVisible()
            ->with(['categories:id,name,slug,color', 'qrCode:id,page_id,token'])
            ->latest('published_at')
            ->limit(6)
            ->get();

        $categories = Category::query()
            ->withCount(['pages' => function ($builder): void {
                $builder->where('status', PageStatus::Published->value)->where('is_demo', false);
            }])
            ->orderBy('sort_order')
            ->get();

        $stats = [
            'pages' => Page::query()->catalogVisible()->count(),
            'views' => (int) Page::query()->sum('views_count'),
            'scans' => (int) Page::query()->sum('scans_count'),
        ];

        return view('public.home', [
            'featuredPages' => $featuredPages,
            'categories' => $categories,
            'stats' => $stats,
        ]);
    }
}
