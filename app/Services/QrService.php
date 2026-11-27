<?php

namespace App\Services;

use App\Models\MediaAsset;
use App\Models\Page;
use App\Models\QrCode;
use Dompdf\Dompdf;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Color\Color;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\Writer\PngWriter;
use Endroid\QrCode\Writer\SvgWriter;
use Endroid\QrCode\Writer\WriterInterface;
use Illuminate\Support\Facades\Storage;

final class QrService
{
    public function createForPage(Page $page): QrCode
    {
        return QrCode::create([
            'page_id' => $page->id,
            'token' => $page->qr_token,
            'target_url' => $page->qrUrl(),
            'foreground' => '#102A43',
            'background' => '#FFFFFF',
            'size' => 720,
            'margin' => 20,
            'corner_style' => 'rounded',
            'error_correction' => 3,
        ]);
    }

    public function render(QrCode $qrCode, string $format = 'png'): string
    {
        return match ($format) {
            'svg' => $this->renderWithWriter($qrCode, new SvgWriter),
            'pdf' => $this->renderPdf($qrCode),
            default => $this->renderWithWriter($qrCode, new PngWriter),
        };
    }

    public function targetUrl(QrCode $qrCode): string
    {
        $page = $qrCode->page;

        return $page instanceof Page ? $page->qrUrl() : (string) $qrCode->target_url;
    }

    private function renderWithWriter(QrCode $qrCode, WriterInterface $writer): string
    {
        $logoPath = $this->logoPath($qrCode);
        $size = max(256, min(2048, (int) $qrCode->size));

        $builder = new Builder(writer: $writer);

        return (string) $builder->build(
            data: $this->targetUrl($qrCode),
            errorCorrectionLevel: $this->errorCorrection((int) $qrCode->error_correction),
            size: $size,
            margin: max(4, min(64, (int) $qrCode->margin)),
            foregroundColor: $this->color($qrCode->foreground, new Color(16, 42, 67)),
            backgroundColor: $this->color($qrCode->background, new Color(255, 255, 255)),
            labelText: (string) ($qrCode->caption ?? ''),
            logoPath: $logoPath,
            logoResizeToWidth: $logoPath !== null ? (int) round($size * 0.15) : null,
            logoPunchoutBackground: $logoPath !== null && ! $writer instanceof SvgWriter,
        )->getString();
    }

    private function renderPdf(QrCode $qrCode): string
    {
        $png = $this->renderWithWriter($qrCode, new PngWriter);
        $caption = trim((string) ($qrCode->caption ?? ''));
        $imageWidth = min(160, max(80, (int) round((int) $qrCode->size / 4.5)));
        $escapedCaption = htmlspecialchars($caption, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $html = '<!doctype html><html lang="ru"><head><meta charset="utf-8">'
            .'<style>'
            .'body{margin:14mm;font-family:DejaVu Sans,Arial,sans-serif;text-align:center;color:#102A43;}'
            .'img{width:'.$imageWidth.'mm;height:auto;display:block;margin:0 auto 8mm;}'
            .'.caption{font-size:14pt;font-weight:600;}'
            .'</style></head><body>'
            .'<img src="data:image/png;base64,'.base64_encode($png).'" alt="QR-код">'
            .($caption !== '' ? '<div class="caption">'.$escapedCaption.'</div>' : '')
            .'</body></html>';

        $dompdf = new Dompdf;
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        return $dompdf->output();
    }

    private function logoPath(QrCode $qrCode): ?string
    {
        if ($qrCode->logo_asset_id) {
            $asset = MediaAsset::query()->find($qrCode->logo_asset_id);
            if ($asset !== null && Storage::disk($asset->disk)->exists($asset->path)) {
                return Storage::disk($asset->disk)->path($asset->path);
            }
        }

        $configured = (string) config('services.qr.logo_path', 'images/branding/university-logo.png');
        $fullPath = public_path($configured);

        return is_file($fullPath) ? $fullPath : null;
    }

    private function color(string $hex, Color $default): Color
    {
        $hex = ltrim($hex, '#');
        if (! preg_match('/^[0-9a-fA-F]{6}$/', $hex)) {
            return $default;
        }

        return new Color(hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2)));
    }

    private function errorCorrection(int $level): ErrorCorrectionLevel
    {
        return match ($level) {
            0 => ErrorCorrectionLevel::Low,
            1 => ErrorCorrectionLevel::Medium,
            2 => ErrorCorrectionLevel::Quartile,
            default => ErrorCorrectionLevel::High,
        };
    }
}
