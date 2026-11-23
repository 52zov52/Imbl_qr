<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Page;
use App\Models\QrCode;
use App\PageStatus;
use App\Services\AnalyticsService;
use App\Services\QrService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;

final class QrController extends Controller
{
    public function __construct(
        private AnalyticsService $analytics,
        private QrService $qrService,
    ) {}

    public function scan(string $token): RedirectResponse
    {
        /** @var QrCode $qrCode */
        $qrCode = QrCode::query()
            ->with('page:id,public_id,status,title')
            ->where('token', $token)
            ->firstOrFail();

        $this->analytics->recordScan($qrCode);
        $page = $qrCode->page;

        if ($page === null || $page->statusEnum() !== PageStatus::Published) {
            return redirect()->route('catalog')->with('warning', 'Страница временно недоступна. QR-код остаётся прежним.');
        }

        return redirect()->route('public.page', ['publicId' => $page->public_id, 'src' => 'qr']);
    }

    public function image(string $publicId, string $format = 'png'): Response
    {
        $format = in_array($format, ['png', 'svg', 'pdf'], true) ? $format : 'png';

        /** @var Page $page */
        $page = Page::query()
            ->with('qrCode')
            ->where('public_id', $publicId)
            ->where('status', PageStatus::Published->value)
            ->firstOrFail();

        $qrCode = $page->qrCode ?? $this->qrService->createForPage($page);

        $contentTypes = [
            'png' => 'image/png',
            'svg' => 'image/svg+xml',
            'pdf' => 'application/pdf',
        ];

        return response($this->qrService->render($qrCode, $format), 200, [
            'Content-Type' => $contentTypes[$format],
            'Content-Disposition' => 'inline; filename="qr-'.$page->public_id.'.'.$format.'"',
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }
}
