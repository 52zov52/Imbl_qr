<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\UploadMediaRequest;
use App\Models\MediaAsset;
use App\Services\AuditService;
use App\Services\MediaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use InvalidArgumentException;

final class MediaController extends Controller
{
    public function __construct(
        private MediaService $mediaService,
        private AuditService $audit,
    ) {}

    public function index(Request $request): View|JsonResponse
    {
        $kind = (string) $request->input('kind');
        $search = trim((string) $request->input('q'));

        $assets = MediaAsset::query()
            ->with('uploader:id,name,display_name')
            ->when($kind !== '', fn ($builder) => $builder->where('kind', $kind))
            ->when($search !== '', function ($builder) use ($search): void {
                $builder->where('original_name', 'like', '%'.$search.'%');
            })
            ->latest()
            ->paginate($request->expectsJson() ? 24 : 18)
            ->withQueryString();

        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json([
                'data' => $assets->getCollection()->map(fn (MediaAsset $asset): array => $this->serialize($asset)),
                'pagination' => [
                    'currentPage' => $assets->currentPage(),
                    'lastPage' => $assets->lastPage(),
                    'total' => $assets->total(),
                ],
            ]);
        }

        return view('admin.media.index', [
            'assets' => $assets,
            'filters' => ['kind' => $kind, 'q' => $search],
        ]);
    }

    public function store(UploadMediaRequest $request): JsonResponse|RedirectResponse
    {
        /** @var UploadedFile $file */
        $file = $request->file('file');

        try {
            $asset = $this->mediaService->upload($file, $request->user());
        } catch (InvalidArgumentException $exception) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'error' => [
                        'code' => 'INVALID_MEDIA',
                        'message' => $exception->getMessage(),
                    ],
                ], 422);
            }

            return back()->with('error', $exception->getMessage());
        }

        $this->audit->log('media.uploaded', MediaAsset::class, $asset->id, 'Загружен файл '.$asset->original_name);

        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json(['data' => $this->serialize($asset)], 201);
        }

        return back()->with('status', 'Файл загружен.');
    }

    public function destroy(MediaAsset $asset): RedirectResponse
    {
        $this->audit->log('media.deleted', MediaAsset::class, $asset->id, 'Удалён файл '.$asset->original_name);
        $this->mediaService->delete($asset);

        return back()->with('status', 'Файл удалён.');
    }

    /** @return array<string, mixed> */
    private function serialize(MediaAsset $asset): array
    {
        $variantUrls = $this->variantUrls($asset);
        $srcsetParts = [];
        foreach ($variantUrls as $width => $url) {
            if (ctype_digit((string) $width)) {
                $srcsetParts[] = $url.' '.$width.'w';
            }
        }

        $publicUrl = $asset->publicUrl();
        $thumbnailUrl = $asset->variantUrl('thumb') ?? $asset->variantUrl('poster') ?? $publicUrl;

        return [
            'id' => $asset->id,
            'uuid' => $asset->uuid,
            'name' => $asset->original_name,
            'kind' => $asset->kind->value,
            'status' => $asset->status->value,
            'mimeType' => $asset->mime_type,
            'sizeBytes' => $asset->size_bytes,
            'width' => $asset->width,
            'height' => $asset->height,
            'durationSeconds' => $asset->duration_seconds === null ? null : (int) $asset->duration_seconds,
            'url' => $publicUrl,
            'posterUrl' => $this->posterUrl($asset),
            'thumbnailUrl' => $thumbnailUrl,
            'srcset' => implode(', ', $srcsetParts),
            'variants' => $variantUrls,
            'variantPaths' => $asset->variants ?? [],
            'metadata' => $asset->metadata ?? [],
            'createdAt' => $asset->created_at?->toIso8601String(),
        ];
    }

    /**
     * Numeric width descriptors plus the original named aliases are returned so
     * the media picker can build both srcset entries and explicit variant URLs.
     *
     * @return array<int|string, string>
     */
    private function variantUrls(MediaAsset $asset): array
    {
        $widths = [
            'thumb' => 320, 'sm' => 640, 'md' => 1024, 'lg' => 1600,
            '320' => 320, '640' => 640, '1024' => 1024, '1600' => 1600,
        ];

        $numericUrls = [];
        $namedUrls = [];
        foreach (($asset->variants ?? []) as $name => $path) {
            if (! is_string($path) || $path === '') {
                continue;
            }

            $key = strtolower((string) $name);
            $width = $widths[$key] ?? (ctype_digit($key) ? (int) $key : null);
            if ($width === null || $width < 1 || $width > 4000) {
                continue;
            }

            $url = Storage::disk($asset->disk)->url($path);
            $numericUrls[$width] = $url;
            if (in_array($key, ['thumb', 'sm', 'md', 'lg'], true)) {
                $namedUrls[$key] = $url;
            }
        }

        ksort($numericUrls);

        return $numericUrls + $namedUrls;
    }

    private function posterUrl(MediaAsset $asset): ?string
    {
        $variants = is_array($asset->variants) ? $asset->variants : [];
        $metadataVariants = data_get($asset->metadata ?? [], 'video.variants', []);
        $metadataVariants = is_array($metadataVariants) ? $metadataVariants : [];
        $posterPath = $variants['poster'] ?? $metadataVariants['poster'] ?? null;

        return is_string($posterPath) && $posterPath !== ''
            ? Storage::disk($asset->disk)->url($posterPath)
            : null;
    }
}
