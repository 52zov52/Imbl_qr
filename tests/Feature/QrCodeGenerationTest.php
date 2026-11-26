<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\QrCode;
use App\Services\QrService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

final class QrCodeGenerationTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_generated_qr_encodes_permanent_scan_url_and_reuses_page_token(): void
    {
        $page = Page::factory()->create();
        $service = app(QrService::class);

        $qrCode = $service->createForPage($page);

        $this->assertSame($page->qr_token, $qrCode->token);
        $this->assertStringContainsString('/q/'.$page->qr_token, $qrCode->target_url);
        $this->assertStringNotContainsString('/p/', $qrCode->target_url);
        $this->assertModelExists($qrCode);
    }

    public function test_render_returns_a_valid_png_image(): void
    {
        $page = Page::factory()->create();
        $qrCode = app(QrService::class)->createForPage($page);

        $image = app(QrService::class)->render($qrCode);

        $this->assertSame("\x89PNG\r\n\x1a\n", substr($image, 0, 8));
        $this->assertGreaterThan(100, strlen($image));
    }

    public function test_render_returns_svg_and_pdf_documents(): void
    {
        $page = Page::factory()->create();
        $qrCode = app(QrService::class)->createForPage($page);
        $service = app(QrService::class);

        $svg = $service->render($qrCode, 'svg');
        $pdf = $service->render($qrCode, 'pdf');

        $this->assertStringContainsString('<svg', $svg);
        $this->assertStringStartsWith('%PDF', $pdf);
    }

    public function test_public_scan_redirects_with_302_and_records_a_scan(): void
    {
        $page = Page::factory()->published()->create();
        $qrCode = QrCode::query()->create([
            'page_id' => $page->id,
            'token' => $page->qr_token,
            'target_url' => $page->qrUrl(),
        ]);

        $response = $this->get(route('public.qr', $qrCode->token));

        $response->assertStatus(302);
        $response->assertRedirect(route('public.page', ['publicId' => $page->public_id, 'src' => 'qr']));
        $this->assertSame(1, (int) $page->fresh()->scans_count);
        $this->assertDatabaseCount('qr_scans', 1);
    }

    public function test_public_page_renders_qr_image_without_recording_a_scan(): void
    {
        $page = Page::factory()->published()->create();
        QrCode::query()->create([
            'page_id' => $page->id,
            'token' => $page->qr_token,
            'target_url' => $page->qrUrl(),
        ]);

        $pageResponse = $this->get(route('public.page', $page->public_id))->assertOk();
        $pageResponse->assertSee($page->qrImageUrl(), false);

        $imageResponse = $this->get($page->qrImageUrl())->assertOk();
        $imageResponse->assertHeader('Content-Type', 'image/png');
        $this->assertSame("\x89PNG\r\n\x1a\n", substr($imageResponse->getContent(), 0, 8));
        $this->assertDatabaseCount('qr_scans', 0);
    }

    public function test_qr_image_is_available_for_draft_preview_without_recording_a_scan(): void
    {
        $page = Page::factory()->create();
        QrCode::query()->create([
            'page_id' => $page->id,
            'token' => $page->qr_token,
            'target_url' => $page->qrUrl(),
        ]);

        $response = $this->get(route('public.qr.image', ['publicId' => $page->public_id, 'format' => 'png']));

        $response->assertOk();
        $response->assertHeader('Content-Type', 'image/png');
        $this->assertSame("\x89PNG\r\n\x1a\n", substr($response->getContent(), 0, 8));
        $this->assertDatabaseCount('qr_scans', 0);
    }
}
