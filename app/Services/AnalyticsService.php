<?php

namespace App\Services;

use App\Models\AnalyticsEvent;
use App\Models\Page;
use App\Models\PageView;
use App\Models\QrCode;
use App\Models\QrScan;
use Illuminate\Http\Request;

final class AnalyticsService
{
    private const BOT_PATTERN = '/bot|crawler|spider|crawling|slurp|semrush|ahrefs|facebookexternalhit|telegrambot|whatsapp|curl|wget|python-requests|headless/i';

    public function __construct(private Request $request) {}

    public function recordView(Page $page, bool $viaQr = false, ?QrCode $qrCode = null): void
    {
        $visitorHash = $this->visitorHash();
        $userAgent = (string) $this->request->userAgent();
        $isBot = $this->isBot($userAgent);
        $location = $this->approximateLocation();

        $deduplicationKey = 'analytics:view:'.hash('sha256', $page->id.'|'.$visitorHash.'|'.$this->request->getClientIp().'|'.now()->format('Y-m-d-H-i'));
        $alreadyRecorded = cache()->add($deduplicationKey, true, now()->addMinutes(5));
        if (! $alreadyRecorded) {
            return;
        }

        PageView::create([
            'page_id' => $page->id,
            'qr_code_id' => $qrCode?->id,
            'visitor_hash' => $visitorHash,
            'session_hash' => hash('sha256', (string) $this->request->session()->getId()),
            'country' => $location['country'],
            'region' => $location['region'],
            'user_agent_hash' => hash('sha256', $userAgent),
            'referrer_host' => $this->referrerHost(),
            'is_bot' => $isBot,
            'is_qr' => $viaQr,
            'created_at' => now(),
        ]);

        if (! $isBot) {
            $page->increment('views_count');
        }
    }

    public function recordScan(QrCode $qrCode): void
    {
        $userAgent = (string) $this->request->userAgent();
        $isBot = $this->isBot($userAgent);
        $location = $this->approximateLocation();
        $visitorHash = $this->visitorHash();

        $deduplicationKey = 'analytics:scan:'.hash('sha256', $qrCode->id.'|'.$visitorHash.'|'.now()->format('Y-m-d-H-i-s'));
        if (! cache()->add($deduplicationKey, true, now()->addMinutes(10))) {
            return;
        }

        QrScan::create([
            'qr_code_id' => $qrCode->id,
            'page_id' => $qrCode->page_id,
            'visitor_hash' => $visitorHash,
            'country' => $location['country'],
            'region' => $location['region'],
            'user_agent_hash' => hash('sha256', $userAgent),
            'is_bot' => $isBot,
            'created_at' => now(),
        ]);

        if (! $isBot) {
            $qrCode->page()->increment('scans_count');
        }
    }

    public function recordEvent(?Page $page, string $type, ?int $mediaAssetId = null, array $metadata = []): void
    {
        if (! preg_match('/^[a-z_]{2,48}$/', $type)) {
            return;
        }

        AnalyticsEvent::create([
            'page_id' => $page?->id,
            'media_asset_id' => $mediaAssetId,
            'type' => $type,
            'visitor_hash' => $this->visitorHash(),
            'metadata' => $metadata === [] ? null : $metadata,
            'created_at' => now(),
        ]);
    }

    private function visitorHash(): string
    {
        $raw = (string) $this->request->cookie('qr_visitor', '');

        return hash('sha256', $raw.'|'.($this->request->getClientIp() ?? '').'|'.config('app.key'));
    }

    private function isBot(string $userAgent): bool
    {
        return preg_match(self::BOT_PATTERN, $userAgent) === 1;
    }

    /** @return array{country: ?string, region: ?string} */
    private function approximateLocation(): array
    {
        $country = $this->request->header('CF-IPCountry');
        $region = $this->request->header('X-Geo-Region');

        return [
            'country' => is_string($country) && preg_match('/^[A-Z]{2}$/', $country) ? $country : null,
            'region' => is_string($region) ? mb_substr($region, 0, 120) : null,
        ];
    }

    private function referrerHost(): ?string
    {
        $referrer = $this->request->header('Referer');
        if (! is_string($referrer)) {
            return null;
        }

        $host = parse_url($referrer, PHP_URL_HOST);

        return is_string($host) ? mb_substr($host, 0, 160) : null;
    }
}
