<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\QrCode;
use App\Services\QrService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

final class PublicQrReliabilityTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_target_url_uses_the_current_scan_url_when_the_stored_target_is_stale(): void
    {
        $page = Page::factory()->create();
        $qrCode = QrCode::query()->create([
            'page_id' => $page->id,
            'token' => $page->qr_token,
            'target_url' => 'http://127.0.0.1:8123/q/legacy-host',
        ]);

        $targetUrl = app(QrService::class)->targetUrl($qrCode);

        $this->assertSame($page->qrUrl(), $targetUrl);
        $this->assertStringEndsWith('/q/'.$page->qr_token, $targetUrl);
        $this->assertStringNotContainsString('127.0.0.1:8123', $targetUrl);
    }

    public function test_target_url_keeps_the_stored_url_when_the_page_no_longer_exists(): void
    {
        $page = Page::factory()->create();
        $storedUrl = 'http://localhost:8123/q/orphaned-token';
        $qrCode = QrCode::query()->create([
            'page_id' => $page->id,
            'token' => $page->qr_token,
            'target_url' => $storedUrl,
        ]);
        $page->delete();

        $targetUrl = app(QrService::class)->targetUrl($qrCode->fresh());

        $this->assertSame($storedUrl, $targetUrl);
    }
}
