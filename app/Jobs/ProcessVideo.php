<?php

namespace App\Jobs;

use App\MediaStatus;
use App\Models\MediaAsset;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;

final class ProcessVideo implements ShouldQueue
{
    use Queueable;

    public int $timeout = 1800;

    public int $tries = 2;

    public function __construct(public int $mediaAssetId) {}

    public function handle(): void
    {
        $asset = MediaAsset::query()->find($this->mediaAssetId);
        if ($asset === null) {
            return;
        }

        $asset->status = MediaStatus::Processing;
        $asset->save();

        $ffmpeg = (string) config('services.media.ffmpeg_path', 'ffmpeg');
        if (! $this->binaryAvailable($ffmpeg)) {
            $asset->status = MediaStatus::Failed;
            $asset->metadata = ['video' => ['error' => 'FFmpeg недоступен на сервере. Укажите FFMPEG_PATH или установите ffmpeg.']];
            $asset->save();

            return;
        }

        $disk = Storage::disk($asset->disk);
        $source = $disk->path($asset->path);
        $directory = dirname($asset->path);
        $base = pathinfo($asset->path, PATHINFO_FILENAME);
        $variants = [];
        $height = (int) ($asset->height ?? 0);

        try {
            $posterPath = $directory.'/'.$base.'-poster.jpg';
            $this->run([
                $ffmpeg, '-y', '-ss', '1', '-i', $source, '-frames:v', '1',
                '-vf', 'scale=640:-2', '-q:v', '4', $disk->path($posterPath),
            ]);
            $variants['poster'] = $posterPath;

            foreach ([480 => 'sd', 720 => 'hd'] as $targetHeight => $name) {
                if ($height > 0 && $height < $targetHeight) {
                    continue;
                }

                $variantPath = $directory.'/'.$base.'-'.$name.'.mp4';
                $this->run([
                    $ffmpeg, '-y', '-i', $source,
                    '-vf', 'scale=-2:'.$targetHeight,
                    '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '26',
                    '-c:a', 'aac', '-b:a', '128k', '-movflags', '+faststart',
                    $disk->path($variantPath),
                ]);
                $variants[$name] = $variantPath;
            }

            $asset->status = MediaStatus::Ready;
            $asset->variants = array_merge($asset->variants ?? [], ['poster' => $variants['poster']]);
            $asset->metadata = ['video' => ['variants' => $variants, 'processed_at' => now()->toIso8601String()]];
            $asset->duration_seconds = $this->duration($ffmpeg, $source);
            $asset->save();
        } catch (\Throwable $exception) {
            report($exception);
            $asset->status = MediaStatus::Failed;
            $asset->metadata = ['video' => ['error' => mb_substr($exception->getMessage(), 0, 500)]];
            $asset->save();
        }
    }

    /** @param array<int, string> $command */
    private function run(array $command): void
    {
        $process = new Process($command);
        $process->setTimeout(1800);
        $process->run();

        if (! $process->isSuccessful()) {
            throw new \RuntimeException(mb_substr($process->getErrorOutput(), 0, 500));
        }
    }

    private function binaryAvailable(string $binary): bool
    {
        $process = new Process([$binary, '-version']);
        $process->run();

        return $process->isSuccessful();
    }

    private function duration(string $ffmpeg, string $source): ?int
    {
        $process = new Process([$ffmpeg, '-i', $source]);
        $process->run();
        $output = $process->getErrorOutput();
        if (preg_match('/Duration:\s*(\d+):(\d+):(\d+)/', $output, $matches)) {
            return (int) $matches[1] * 3600 + (int) $matches[2] * 60 + (int) $matches[3];
        }

        return null;
    }
}
