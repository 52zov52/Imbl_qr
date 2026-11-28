<?php

namespace App\Services;

use App\Jobs\ProcessVideo;
use App\MediaKind;
use App\MediaStatus;
use App\Models\MediaAsset;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class MediaService
{
    private const MIME_KINDS = [
        'image/jpeg' => MediaKind::Image,
        'image/png' => MediaKind::Image,
        'image/webp' => MediaKind::Image,
        'image/gif' => MediaKind::Image,
        'image/svg+xml' => MediaKind::Image,
        'video/mp4' => MediaKind::Video,
        'video/webm' => MediaKind::Video,
        'audio/mpeg' => MediaKind::Audio,
        'audio/wav' => MediaKind::Audio,
        'audio/x-wav' => MediaKind::Audio,
        'audio/ogg' => MediaKind::Audio,
        'audio/mp4' => MediaKind::Audio,
        'audio/x-m4a' => MediaKind::Audio,
        'application/pdf' => MediaKind::Document,
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => MediaKind::Document,
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => MediaKind::Document,
        'application/vnd.openxmlformats-officedocument.presentationml.presentation' => MediaKind::Document,
        'application/zip' => MediaKind::Document,
        'text/plain' => MediaKind::Document,
    ];

    public function upload(UploadedFile $file, User $user): MediaAsset
    {
        $mime = (string) ($file->getMimeType() ?? 'application/octet-stream');
        $kind = self::MIME_KINDS[$mime] ?? null;
        if ($kind === null) {
            throw new \InvalidArgumentException('Неподдерживаемый тип файла: '.$mime);
        }

        if ($file->getSize() > $this->maxBytesFor($kind)) {
            throw new \InvalidArgumentException('Файл превышает допустимый размер');
        }

        if ($mime === 'image/svg+xml') {
            $content = $this->sanitizeSvg((string) file_get_contents($file->getRealPath()));
        } else {
            $content = null;
        }

        $uuid = (string) Str::uuid();
        $extension = $this->extensionFor($mime, $file->getClientOriginalExtension());
        $path = $this->makePath($kind, $uuid, $extension);
        $disk = (string) config('services.media.disk', 'public');

        if ($content !== null) {
            Storage::disk($disk)->put($path, $content, 'public');
        } else {
            Storage::disk($disk)->putFileAs(dirname($path), $file, basename($path), 'public');
        }

        $size = $kind === MediaKind::Image && $mime !== 'image/svg+xml'
            ? @getimagesize($file->getRealPath())
            : false;
        $queueProcessing = $kind === MediaKind::Video && $this->queueVideoProcessing();
        $asset = MediaAsset::create([
            'uuid' => $uuid,
            'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
            'path' => $path,
            'disk' => $disk,
            'mime_type' => $mime,
            'kind' => $kind,
            'size_bytes' => $file->getSize(),
            'width' => is_array($size) ? (int) $size[0] : null,
            'height' => is_array($size) ? (int) $size[1] : null,
            'status' => $queueProcessing ? MediaStatus::Processing : MediaStatus::Ready,
            'metadata' => $kind === MediaKind::Video && ! $queueProcessing ? $this->originalVideoMetadata() : null,
            'uploaded_by' => $user->id,
        ]);

        if ($kind === MediaKind::Image && $mime !== 'image/svg+xml') {
            $asset->variants = $this->createImageVariants($asset, $file->getRealPath());
            $asset->save();
        }

        if ($queueProcessing) {
            ProcessVideo::dispatch($asset->id);
        }

        return $asset;
    }

    private function queueVideoProcessing(): bool
    {
        return config('services.media.video_mode') === 'queue';
    }

    /** @return array<string, array<string, string>> */
    private function originalVideoMetadata(): array
    {
        return ['video' => ['note' => 'Оригинал без FFmpeg-обработки: постер и SD/HD-варианты не созданы.']];
    }

    private function maxBytesFor(MediaKind $kind): int
    {
        $configKey = $kind === MediaKind::Video ? 'video_max_kb' : 'image_max_kb';

        return (int) config("services.media.{$configKey}", 102400) * 1024;
    }

    /** @return array<string, string> */
    public function createImageVariants(MediaAsset $asset, string $sourcePath): array
    {
        $info = @getimagesize($sourcePath);
        if ($info === false) {
            return [];
        }

        $source = match ($info['mime']) {
            'image/jpeg' => @imagecreatefromjpeg($sourcePath),
            'image/png' => @imagecreatefrompng($sourcePath),
            'image/webp' => @imagecreatefromwebp($sourcePath),
            'image/gif' => @imagecreatefromgif($sourcePath),
            default => false,
        };

        if ($source === false) {
            return [];
        }

        $variants = [];
        $directory = dirname($asset->path);
        $base = pathinfo($asset->path, PATHINFO_FILENAME);

        foreach (['thumb' => 320, 'sm' => 640, 'md' => 1024, 'lg' => 1600] as $name => $width) {
            if (imagesx($source) <= $width && $name !== 'thumb') {
                continue;
            }

            $targetWidth = min($width, imagesx($source));
            $targetHeight = max(1, (int) round(imagesy($source) * ($targetWidth / imagesx($source))));
            $canvas = imagecreatetruecolor($targetWidth, $targetHeight);
            imagealphablending($canvas, false);
            imagesavealpha($canvas, true);
            imagecopyresampled($canvas, $source, 0, 0, 0, 0, $targetWidth, $targetHeight, imagesx($source), imagesy($source));

            $variantPath = $directory.'/'.$base.'-'.$name.'.webp';
            ob_start();
            imagewebp($canvas, null, 82);
            Storage::disk($asset->disk)->put($variantPath, ob_get_clean(), 'public');
            imagedestroy($canvas);
            $variants[$name] = $variantPath;
        }

        imagedestroy($source);

        return $variants;
    }

    public function sanitizeSvg(string $svg): string
    {
        $svg = preg_replace('/<\s*(script|foreignObject|iframe|object|embed)\b[^>]*>.*?<\s*\/\s*\1\s*>/is', '', $svg) ?? '';
        $svg = preg_replace('/<\s*(script|foreignObject|iframe|object|embed)\b[^>]*\/?>/is', '', $svg) ?? '';
        $svg = preg_replace('/\bon[a-z]+\s*=\s*(["\']).*?\1/is', '', $svg) ?? '';
        $svg = preg_replace('/href\s*=\s*(["\'])\s*javascript:.*?\1/is', '', $svg) ?? '';
        $svg = preg_replace('/<\?xml.*?\?>/is', '', $svg) ?? '';
        $svg = preg_replace('/<!DOCTYPE[^>]*>/is', '', $svg) ?? '';

        return $svg;
    }

    public function delete(MediaAsset $asset): void
    {
        $disk = Storage::disk($asset->disk);
        $disk->delete($asset->path);
        foreach ($asset->variants ?? [] as $path) {
            if (is_string($path)) {
                $disk->delete($path);
            }
        }
        foreach (($asset->metadata['video']['variants'] ?? []) as $path) {
            if (is_string($path)) {
                $disk->delete($path);
            }
        }
        $asset->delete();
    }

    private function makePath(MediaKind $kind, string $uuid, string $extension): string
    {
        return 'media/'.$kind->value.'/'.now()->format('Y/m').'/'.$uuid.'.'.$extension;
    }

    private function extensionFor(string $mime, string $fallback): string
    {
        $map = [
            'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp',
            'image/gif' => 'gif', 'image/svg+xml' => 'svg', 'video/mp4' => 'mp4',
            'video/webm' => 'webm', 'audio/mpeg' => 'mp3', 'audio/wav' => 'wav',
            'audio/x-wav' => 'wav', 'audio/ogg' => 'ogg', 'audio/mp4' => 'm4a',
            'audio/x-m4a' => 'm4a', 'application/pdf' => 'pdf',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
            'application/vnd.openxmlformats-officedocument.presentationml.presentation' => 'pptx',
            'application/zip' => 'zip', 'text/plain' => 'txt',
        ];

        $extension = $map[$mime] ?? Str::lower($fallback);

        return preg_match('/^[a-z0-9]{1,8}$/', $extension) ? $extension : 'bin';
    }
}
