<?php

namespace Tests\Feature;

use App\Jobs\ProcessVideo;
use App\MediaKind;
use App\MediaStatus;
use App\Models\MediaAsset;
use App\Models\User;
use App\Services\MediaService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class MediaUploadTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_unauthenticated_upload_returns_401_json_error(): void
    {
        $response = $this->postJson(route('api.v1.admin.media.store'), []);

        $response->assertUnauthorized();
        $response->assertJsonPath('error.code', 'UNAUTHENTICATED');
    }

    public function test_image_upload_creates_an_asset_and_optimized_variants(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create();
        $file = UploadedFile::fake()->image('campus.png', 1200, 800);

        $response = $this->actingAs($admin)->post(
            route('api.v1.admin.media.store'),
            ['file' => $file],
            ['Accept' => 'application/json'],
        );

        $response->assertCreated();
        $response->assertJsonPath('data.kind', 'image');
        $response->assertJsonPath('data.status', 'ready');

        $asset = MediaAsset::query()->where('original_name', 'campus.png')->firstOrFail();
        Storage::disk('public')->assertExists($asset->path);
        $this->assertNotEmpty($asset->variants);
        Storage::disk('public')->assertExists($asset->variants['thumb']);
    }

    public function test_disallowed_mime_type_is_rejected_without_creating_an_asset(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create();
        $file = UploadedFile::fake()->create('payload.exe', 4, 'application/x-msdownload');

        $response = $this->actingAs($admin)->post(
            route('api.v1.admin.media.store'),
            ['file' => $file],
            ['Accept' => 'application/json'],
        );

        $response->assertUnprocessable();
        $response->assertJsonPath('error.code', 'INVALID_MEDIA');
        $this->assertDatabaseCount('media_assets', 0);
    }

    public function test_image_larger_than_100_mb_is_rejected_without_creating_an_asset(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create();
        $file = UploadedFile::fake()->create('too-large.png', 101 * 1024, 'image/png');

        $response = $this->actingAs($admin)->post(
            route('api.v1.admin.media.store'),
            ['file' => $file],
            ['Accept' => 'application/json'],
        );

        $response->assertUnprocessable();
        $response->assertJsonPath('error.code', 'INVALID_MEDIA');
        $this->assertDatabaseCount('media_assets', 0);
    }

    public function test_svg_is_sanitized_before_it_is_written_to_storage(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create();
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)">'
            .'<script>alert(2)</script><rect width="10" height="10" fill="#0A4093" /></svg>';
        $file = UploadedFile::fake()->createWithContent('logo.svg', $svg)->mimeType('image/svg+xml');

        $this->actingAs($admin)->post(
            route('api.v1.admin.media.store'),
            ['file' => $file],
            ['Accept' => 'application/json'],
        )->assertCreated();

        $asset = MediaAsset::query()->where('original_name', 'logo.svg')->firstOrFail();
        $stored = Storage::disk('public')->get($asset->path);

        $this->assertStringNotContainsString('<script', $stored);
        $this->assertStringNotContainsString('onload', $stored);
        $this->assertStringContainsString('<rect', $stored);
    }

    public function test_video_upload_dispatches_processing_with_the_asset_id(): void
    {
        Storage::fake('public');
        Queue::fake([ProcessVideo::class]);
        $admin = User::factory()->create();
        $file = UploadedFile::fake()->create('lecture.mp4', 16, 'video/mp4');

        $this->actingAs($admin)->post(
            route('api.v1.admin.media.store'),
            ['file' => $file],
            ['Accept' => 'application/json'],
        )->assertCreated();

        $asset = MediaAsset::query()->where('original_name', 'lecture.mp4')->firstOrFail();
        $this->assertSame(MediaStatus::Processing, $asset->status);
        Queue::assertPushed(ProcessVideo::class, fn (ProcessVideo $job): bool => $job->mediaAssetId === $asset->id);
    }

    public function test_video_processing_fails_honestly_when_ffmpeg_is_unavailable(): void
    {
        config()->set('services.media.ffmpeg_path', 'ffmpeg-does-not-exist-qr-space');
        $asset = MediaAsset::factory()->create([
            'kind' => MediaKind::Video,
            'status' => MediaStatus::Processing,
            'mime_type' => 'video/mp4',
        ]);

        (new ProcessVideo($asset->id))->handle();

        $fresh = $asset->fresh();
        $this->assertSame(MediaStatus::Failed, $fresh->status);
        $this->assertStringContainsString('FFmpeg', (string) ($fresh->metadata['video']['error'] ?? ''));
    }

    public function test_svg_sanitizer_removes_event_handlers_and_javascript_links(): void
    {
        $service = app(MediaService::class);
        $svg = '<svg onload="alert(1)"><a href="javascript:alert(2)">x</a></svg>';

        $sanitized = $service->sanitizeSvg($svg);

        $this->assertStringNotContainsString('onload', $sanitized);
        $this->assertStringNotContainsString('javascript:', $sanitized);
    }
}
