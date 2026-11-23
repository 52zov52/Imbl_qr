<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Page;
use App\Models\PageView;
use App\Models\QrScan;
use App\PageStatus;
use Illuminate\View\View;

final class DashboardController extends Controller
{
    public function index(): View
    {
        $metrics = [
            'pages' => Page::query()->count(),
            'published' => Page::query()->where('status', PageStatus::Published->value)->count(),
            'drafts' => Page::query()->where('status', PageStatus::Draft->value)->count(),
            'viewsToday' => PageView::query()->whereDate('created_at', today())->where('is_bot', false)->count(),
            'scansToday' => QrScan::query()->whereDate('created_at', today())->where('is_bot', false)->count(),
        ];

        $recentPages = Page::query()
            ->with(['creator:id,name,display_name', 'qrCode:id,page_id,token'])
            ->latest()
            ->limit(8)
            ->get();

        return view('admin.dashboard', [
            'metrics' => $metrics,
            'recentPages' => $recentPages,
        ]);
    }
}
