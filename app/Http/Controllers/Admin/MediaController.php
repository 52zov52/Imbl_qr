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
            'url' => $asset->publicUrl(),
            'thumbnailUrl' => $asset->variantUrl('thumb') ?? $asset->variantUrl('poster') ?? $asset->publicUrl(),
            'variants' => $asset->variants ?? [],
            'metadata' => $asset->metadata ?? [],
            'createdAt' => $asset->created_at?->toIso8601String(),
        ];
    }
}
