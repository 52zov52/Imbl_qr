<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateQrRequest;
use App\Models\Page;
use App\Models\QrCode;
use App\Services\AuditService;
use App\Services\QrService;
use App\Support\StyleCompiler;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\View\View;

final class QrController extends Controller
{
    public function __construct(
        private QrService $qrService,
        private AuditService $audit,
    ) {}

    public function show(Page $page): View
    {
        $qrCode = $page->qrCode ?? $this->qrService->createForPage($page);

        return view('admin.qr.show', [
            'page' => $page,
            'qrCode' => $qrCode,
            'previewDataUri' => 'data:image/png;base64,'.base64_encode($this->qrService->render($qrCode)),
        ]);
    }

    public function image(Page $page, string $format = 'png'): Response
    {
        $format = in_array($format, ['png', 'svg', 'pdf'], true) ? $format : 'png';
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

    public function update(UpdateQrRequest $request, Page $page): RedirectResponse
    {
        $qrCode = $page->qrCode ?? $this->qrService->createForPage($page);
        $foreground = StyleCompiler::color((string) $request->input('foreground'));
        $background = StyleCompiler::color((string) $request->input('background'));

        $qrCode->update([
            'foreground' => $foreground ?? '#102A43',
            'background' => $background ?? '#FFFFFF',
            'size' => (int) $request->input('size'),
            'margin' => (int) $request->input('margin'),
            'caption' => $request->input('caption'),
            'error_correction' => (int) $request->input('error_correction'),
            'logo_asset_id' => $request->input('logo_asset_id') ?: null,
            'updated_by' => $request->user()?->id,
        ]);

        $this->audit->log('qr.updated', QrCode::class, $qrCode->id, 'Изменён дизайн QR-кода страницы «'.$page->title.'»');

        return back()->with('status', 'Дизайн QR-кода обновлён. Адрес и токен не изменились.');
    }
}
