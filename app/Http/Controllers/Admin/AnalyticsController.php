<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Page;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class AnalyticsController extends Controller
{
    public function index(Request $request): View
    {
        [$from, $to] = $this->period($request);
        $pageId = $this->pageFilter($request);
        $selectedPage = $pageId !== null ? Page::query()->find($pageId) : null;

        $viewsQuery = DB::table('page_views')
            ->whereBetween('created_at', [$from, $to])
            ->where('is_bot', false);
        $scansQuery = DB::table('qr_scans')
            ->whereBetween('created_at', [$from, $to])
            ->where('is_bot', false);

        if ($pageId !== null) {
            $viewsQuery->where('page_id', $pageId);
            $scansQuery->where('page_id', $pageId);
        }

        $summary = [
            'views' => (clone $viewsQuery)->count(),
            'scans' => (clone $scansQuery)->count(),
            'uniqueVisitors' => (clone $viewsQuery)->whereNotNull('visitor_hash')->distinct()->count('visitor_hash'),
            'qrViews' => (clone $viewsQuery)->where('is_qr', true)->count(),
        ];

        $dateExpression = DB::connection()->getDriverName() === 'sqlite'
            ? 'date(created_at)'
            : 'DATE(created_at)';

        $viewsByDay = (clone $viewsQuery)
            ->selectRaw($dateExpression.' as day, COUNT(*) as total')
            ->groupBy('day')
            ->orderBy('day')
            ->pluck('total', 'day')
            ->all();

        $scansByDay = (clone $scansQuery)
            ->selectRaw($dateExpression.' as day, COUNT(*) as total')
            ->groupBy('day')
            ->orderBy('day')
            ->pluck('total', 'day')
            ->all();

        $days = [];
        for ($date = $from->copy(); $date->lte($to); $date = $date->addDay()) {
            $key = $date->toDateString();
            $days[] = [
                'date' => $key,
                'views' => (int) ($viewsByDay[$key] ?? 0),
                'scans' => (int) ($scansByDay[$key] ?? 0),
            ];
        }

        $topPages = Page::query()
            ->withCount([
                'views as period_views' => function ($builder) use ($from, $to, $pageId): void {
                    $builder->whereBetween('created_at', [$from, $to])->where('is_bot', false);
                    if ($pageId !== null) {
                        $builder->where('page_id', $pageId);
                    }
                },
                'scans as period_scans' => function ($builder) use ($from, $to, $pageId): void {
                    $builder->whereBetween('created_at', [$from, $to])->where('is_bot', false);
                    if ($pageId !== null) {
                        $builder->where('page_id', $pageId);
                    }
                },
            ])
            ->when($pageId !== null, fn ($builder) => $builder->where('id', $pageId))
            ->orderByDesc('period_views')
            ->limit(10)
            ->get();

        return view('admin.analytics.index', [
            'summary' => $summary,
            'days' => $days,
            'topPages' => $topPages,
            'filters' => [
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
                'pageId' => $pageId,
            ],
            'selectedPage' => $selectedPage,
            'allPages' => Page::query()->orderBy('title')->get(['id', 'title']),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        [$from, $to] = $this->period($request);
        $pageId = $this->pageFilter($request);

        $pages = Page::query()
            ->withCount([
                'views as period_views' => fn ($builder) => $builder->whereBetween('created_at', [$from, $to])->where('is_bot', false),
                'scans as period_scans' => fn ($builder) => $builder->whereBetween('created_at', [$from, $to])->where('is_bot', false),
            ])
            ->when($pageId !== null, fn ($builder) => $builder->where('id', $pageId))
            ->orderBy('title')
            ->get();

        $callback = function () use ($pages): void {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, ['page_id', 'title', 'public_url', 'views', 'qr_scans'], ';');

            foreach ($pages as $page) {
                fputcsv($handle, [
                    $page->public_id,
                    $page->title,
                    $page->publicUrl(),
                    $page->period_views,
                    $page->period_scans,
                ], ';');
            }

            fclose($handle);
        };

        return response()->stream($callback, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="analytics-'.now()->toDateString().'.csv"',
        ]);
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    private function period(Request $request): array
    {
        $to = CarbonImmutable::now();
        $from = $to->subDays(29);

        $fromInput = $request->input('from');
        $toInput = $request->input('to');

        if (is_string($fromInput) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fromInput)) {
            $parsed = CarbonImmutable::createFromFormat('Y-m-d', $fromInput);
            if ($parsed !== false) {
                $from = $parsed->startOfDay();
            }
        }
        if (is_string($toInput) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $toInput)) {
            $parsed = CarbonImmutable::createFromFormat('Y-m-d', $toInput);
            if ($parsed !== false) {
                $to = $parsed->endOfDay();
            }
        }

        if ($from->gt($to)) {
            [$from, $to] = [$to->startOfDay(), $from->endOfDay()];
        }

        return [$from, $to];
    }

    private function pageFilter(Request $request): ?int
    {
        $value = $request->input('page_id');

        return is_numeric($value) && (int) $value > 0 ? (int) $value : null;
    }
}
