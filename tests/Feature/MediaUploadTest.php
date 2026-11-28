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
        $response->assertJsonPath('data.mimeType', 'image/png');
        $response->assertJsonPath('data.width', 1200);
        $response->assertJsonPath('data.height', 800);
        $response->assertJsonPath('data.durationSeconds', null);
        $response->assertJsonPath('data.posterUrl', null);
        $this->assertArrayHasKey('320', $response->json('data.variants'));
        $this->assertArrayHasKey('640', $response->json('data.variants'));
        $this->assertStringContainsString(' 320w', (string) $response->json('data.srcset'));
        $this->assertStringContainsString(' 640w', (string) $response->json('data.srcset'));

        $asset = MediaAsset::query()->where('original_name', 'campus.png')->firstOrFail();
        Storage::disk('public')->assertExists($asset->path);
        $this->assertNotEmpty($asset->variants);
        Storage::disk('public')->assertExists($asset->variants['thumb']);
        $this->assertSame(Storage::disk('public')->url($asset->variants['thumb']), $response->json('data.variants.320'));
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

    public function test_video_is_ready_as_original_without_processing_by_default(): void
    {
        Storage::fake('public');
        Queue::fake([ProcessVideo::class]);
        $admin = User::factory()->create();
        $file = UploadedFile::fake()->create('original.mp4', 16, 'video/mp4');

        $response = $this->actingAs($admin)->post(
            route('api.v1.admin.media.store'),
            ['file' => $file],
            ['Accept' => 'application/json'],
        );

        $response->assertCreated();
        $response->assertJsonPath('data.status', MediaStatus::Ready->value);
        $response->assertJsonPath('data.variants', []);

        $asset = MediaAsset::query()->where('original_name', 'original.mp4')->firstOrFail();
        $this->assertSame(MediaStatus::Ready, $asset->status);
        $this->assertStringContainsString('оригинал', mb_strtolower((string) ($asset->metadata['video']['note'] ?? '')));
        Queue::assertNotPushed(ProcessVideo::class);
    }

    public function test_video_upload_dispatches_processing_with_the_asset_id(): void
    {
        config()->set('services.media.video_mode', 'queue');
        Storage::fake('public');
        Queue::fake([ProcessVideo::class]);
        $admin = User::factory()->create();
        $file = UploadedFile::fake()->create('lecture.mp4', 16, 'video/mp4');

        $response = $this->actingAs($admin)->post(
            route('api.v1.admin.media.store'),
            ['file' => $file],
            ['Accept' => 'application/json'],
        );

        $response->assertCreated();
        $response->assertJsonPath('data.kind', 'video');
        $response->assertJsonPath('data.status', MediaStatus::Processing->value);
        $response->assertJsonPath('data.mimeType', 'video/mp4');
        $response->assertJsonPath('data.durationSeconds', null);
        $response->assertJsonPath('data.posterUrl', null);
        $response->assertJsonPath('data.variants', []);
        $response->assertJsonPath('data.srcset', '');

        $asset = MediaAsset::query()->where('original_name', 'lecture.mp4')->firstOrFail();
        $this->assertSame(MediaStatus::Processing, $asset->status);
        Queue::assertPushed(ProcessVideo::class, fn (ProcessVideo $job): bool => $job->mediaAssetId === $asset->id);
    }

    public function test_video_limit_is_600_mb_from_config(): void
    {
        Storage::fake('public');
        Queue::fake([ProcessVideo::class]);
        $admin = User::factory()->create();
        $maxKilobytes = (int) config('services.media.video_max_kb');
        $this->assertSame(614400, $maxKilobytes);

        $response = $this->actingAs($admin)->post(
            route('api.v1.admin.media.store'),
            ['file' => UploadedFile::fake()->create('at-limit.mp4', $maxKilobytes, 'video/mp4')],
            ['Accept' => 'application/json'],
        );

        $response->assertCreated();
        $response->assertJsonPath('data.sizeBytes', $maxKilobytes * 1024);

        $tooLarge = $this->actingAs($admin)->post(
            route('api.v1.admin.media.store'),
            ['file' => UploadedFile::fake()->create('over-limit.mp4', $maxKilobytes + 1, 'video/mp4')],
            ['Accept' => 'application/json'],
        );

        $tooLarge->assertUnprocessable();
        $tooLarge->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertDatabaseCount('media_assets', 1);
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

    public function test_uploaded_image_serializes_public_urls_named_and_numeric_variants_and_srcset(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create();
        $file = UploadedFile::fake()->image('campus.png', 1200, 800);

        $response = $this->actingAs($admin)->postJson(
            route('api.v1.admin.media.store'),
            ['file' => $file],
        );

        $response->assertCreated();
        $data = $response->json('data');

        $this->assertMatchesRegularExpression('~^(?:https?://[^/]+)?/storage/~', (string) $data['url']);
        $this->assertMatchesRegularExpression('~^(?:https?://[^/]+)?/storage/~', (string) $data['thumbnailUrl']);
        $this->assertSame('ready', $data['status']);
        $this->assertSame('image/png', $data['mimeType']);
        $this->assertSame(1200, $data['width']);
        $this->assertSame(800, $data['height']);

        $this->assertArrayHasKey(320, $data['variants']);
        $this->assertArrayHasKey(640, $data['variants']);
        $this->assertArrayHasKey(1024, $data['variants']);
        $this->assertArrayHasKey('thumb', $data['variants']);
        $this->assertArrayHasKey('sm', $data['variants']);
        $this->assertArrayHasKey('md', $data['variants']);
        $this->assertSame($data['variants'][320], $data['variants']['thumb']);
        $this->assertSame($data['variants'][640], $data['variants']['sm']);

        $this->assertStringContainsString(' 320w', (string) $data['srcset']);
        $this->assertStringContainsString(' 1024w', (string) $data['srcset']);
        $this->assertStringNotContainsString('thumb 320w', (string) $data['srcset']);

        foreach (array_values($data['variants']) as $url) {
            $this->assertMatchesRegularExpression('~^(?:https?://[^/]+)?/storage/~', (string) $url);
        }
    }

    public function test_media_index_serializes_video_poster_url_from_variants(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create();
        MediaAsset::factory()->create([
            'kind' => MediaKind::Video,
            'status' => MediaStatus::Failed,
            'mime_type' => 'video/mp4',
            'path' => 'media/video/lecture.mp4',
            'variants' => ['poster' => 'media/video/poster.jpg'],
            'metadata' => ['video' => ['variants' => ['poster' => 'media/video/fallback.jpg']]],
        ]);

        $response = $this->actingAs($admin)->getJson(route('api.v1.admin.media.index'));

        $response->assertOk();
        $response->assertJsonPath('data.0.url', Storage::disk('public')->url('media/video/lecture.mp4'));
        $response->assertJsonPath('data.0.posterUrl', Storage::disk('public')->url('media/video/poster.jpg'));
        $response->assertJsonPath('data.0.status', 'failed');
        $response->assertJsonPath('data.0.mimeType', 'video/mp4');
    }

    public function test_media_index_returns_relative_public_disk_urls_independent_of_app_host(): void
    {
        MediaAsset::factory()->create([
            'original_name' => 'campus.png',
            'path' => 'media/image/campus.png',
            'variants' => ['thumb' => 'media/image/campus-thumb.webp'],
        ]);
        $admin = User::factory()->create();

        $response = $this->actingAs($admin)->getJson(route('api.v1.admin.media.index'));

        $response->assertOk();
        $response->assertJsonPath('data.0.url', '/storage/media/image/campus.png');
        $response->assertJsonPath('data.0.thumbnailUrl', '/storage/media/image/campus-thumb.webp');
        $response->assertJsonPath('data.0.variants.thumb', '/storage/media/image/campus-thumb.webp');
        $response->assertJsonPath('data.0.srcset', '/storage/media/image/campus-thumb.webp 320w');
    }

    public function test_media_index_preserves_absolute_urls_for_externally_hosted_disks(): void
    {
        config()->set('filesystems.disks.cdn', [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => 'https://cdn.example.test/assets',
        ]);
        MediaAsset::factory()->create([
            'disk' => 'cdn',
            'path' => 'media/image/campus.png',
        ]);
        $admin = User::factory()->create();

        $response = $this->actingAs($admin)->getJson(route('api.v1.admin.media.index'));

        $response->assertOk();
        $response->assertJsonPath('data.0.url', 'https://cdn.example.test/assets/media/image/campus.png');
    }
}
