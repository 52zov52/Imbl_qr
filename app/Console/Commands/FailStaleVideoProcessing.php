<?php

namespace App\Console\Commands;

use App\MediaKind;
use App\MediaStatus;
use App\Models\MediaAsset;
use Illuminate\Console\Command;

final class FailStaleVideoProcessing extends Command
{
    protected $signature = 'media:fail-stale-processing';

    protected $description = 'Resolve video assets stuck in processing';

    public function handle(): int
    {
        $timeoutMinutes = max(1, (int) config('services.media.processing_timeout_minutes', 30));
        $useOriginal = config('services.media.video_mode') !== 'queue';
        $cutoff = now()->subMinutes($timeoutMinutes);
        $resolvedCount = 0;

        MediaAsset::query()
            ->where('kind', MediaKind::Video->value)
            ->where('status', MediaStatus::Processing->value)
            ->where('updated_at', '<', $cutoff)
            ->eachById(function (MediaAsset $asset) use ($timeoutMinutes, $useOriginal, &$resolvedCount): void {
                $metadata = $asset->metadata ?? [];
                $video = is_array($metadata['video'] ?? null) ? $metadata['video'] : [];

                if ($useOriginal) {
                    unset($video['error']);
                    $video['note'] = "Оригинал без FFmpeg-обработки: задание не завершилось за {$timeoutMinutes} мин.";
                    $asset->status = MediaStatus::Ready;
                } else {
                    $video['error'] = "Обработка видео прервана: задание не завершилось за {$timeoutMinutes} мин. Проверьте queue worker и FFmpeg.";
                    $asset->status = MediaStatus::Failed;
                }

                $metadata['video'] = $video;
                $asset->metadata = $metadata;
                $asset->save();
                $resolvedCount++;
            });

        $this->info($useOriginal
            ? "Переведено на оригинал: {$resolvedCount}"
            : "Помечено как неудачные: {$resolvedCount}");

        return self::SUCCESS;
    }
}
