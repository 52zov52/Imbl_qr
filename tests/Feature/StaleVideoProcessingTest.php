<?php

namespace Tests\Feature;

use App\MediaKind;
use App\MediaStatus;
use App\Models\MediaAsset;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

final class StaleVideoProcessingTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_stale_video_becomes_ready_with_original_in_default_mode(): void
    {
        config()->set('services.media.processing_timeout_minutes', 30);

        $stale = MediaAsset::factory()->create([
            'kind' => MediaKind::Video,
            'mime_type' => 'video/mp4',
            'status' => MediaStatus::Processing,
            'path' => 'media/video/stuck.mp4',
            'updated_at' => now()->subMinutes(31),
        ]);

        $this->artisan('media:fail-stale-processing')->assertSuccessful();

        $fresh = $stale->fresh();
        $this->assertSame(MediaStatus::Ready, $fresh->status);
        $this->assertSame('media/video/stuck.mp4', $fresh->path);
        $this->assertStringContainsString('оригинал', mb_strtolower((string) ($fresh->metadata['video']['note'] ?? '')));
    }

    public function test_stale_video_is_marked_failed_and_fresh_video_stays_processing(): void
    {
        config()->set('services.media.processing_timeout_minutes', 30);
        config()->set('services.media.video_mode', 'queue');

        $stale = MediaAsset::factory()->create([
            'kind' => MediaKind::Video,
            'mime_type' => 'video/mp4',
            'status' => MediaStatus::Processing,
            'updated_at' => now()->subMinutes(31),
        ]);
        $fresh = MediaAsset::factory()->create([
            'kind' => MediaKind::Video,
            'mime_type' => 'video/mp4',
            'status' => MediaStatus::Processing,
            'updated_at' => now()->subMinutes(5),
        ]);

        $this->artisan('media:fail-stale-processing')->assertSuccessful();

        $staleFresh = $stale->fresh();
        $this->assertSame(MediaStatus::Failed, $staleFresh->status);
        $this->assertStringContainsString('queue worker', (string) ($staleFresh->metadata['video']['error'] ?? ''));
        $this->assertSame(MediaStatus::Processing, $fresh->fresh()->status);
    }
}
