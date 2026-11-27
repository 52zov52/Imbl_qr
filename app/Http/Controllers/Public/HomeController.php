<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Page;
use Illuminate\View\View;

final class HomeController extends Controller
{
    public function index(): View
    {
        $featuredPages = Page::query()
            ->catalogVisible()
            ->with('qrCode:id,page_id,token')
            ->latest('published_at')
            ->limit(6)
            ->get();

        $stats = [
            'pages' => Page::query()->catalogVisible()->count(),
            'views' => (int) Page::query()->sum('views_count'),
            'scans' => (int) Page::query()->sum('scans_count'),
        ];

        return view('public.home', [
            'featuredPages' => $featuredPages,
            'stats' => $stats,
        ]);
    }
}
