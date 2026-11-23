<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\SaveDraftRequest;
use App\Models\Page;
use App\Services\AuditService;
use App\Services\PageService;
use App\Support\PageDocument;
use App\VersionKind;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

final class EditorApiController extends Controller
{
    public function __construct(
        private PageService $pageService,
        private AuditService $audit,
    ) {}

    public function getDocument(Page $page): JsonResponse
    {
        return response()->json([
            'data' => [
                'document' => PageDocument::normalize($page->draft_document),
                'versionId' => $page->current_version_id,
                'updatedAt' => $page->updated_at?->toIso8601String(),
                'status' => $page->statusEnum()->value,
            ],
        ]);
    }

    public function acquireLock(Page $page, Request $request): JsonResponse
    {
        $sessionToken = $this->validateSessionToken($request);
        if (! $this->pageService->acquireLock($page, $request->user(), $sessionToken)) {
            return response()->json([
                'error' => [
                    'code' => 'LOCKED',
                    'message' => 'Страницу редактирует другой администратор.',
                ],
            ], 409);
        }

        return response()->json(['data' => ['locked' => true, 'expiresAt' => now()->addMinutes(5)->toIso8601String()]]);
    }

    public function heartbeat(Page $page, Request $request): JsonResponse
    {
        $sessionToken = $this->validateSessionToken($request);
        if (! $this->pageService->heartbeat($page, $request->user(), $sessionToken)) {
            return response()->json([
                'error' => [
                    'code' => 'LOCK_LOST',
                    'message' => 'Блокировка редактирования утеряна.',
                ],
            ], 409);
        }

        return response()->json(['data' => ['locked' => true]]);
    }

    public function releaseLock(Page $page, Request $request): JsonResponse
    {
        $sessionToken = $this->validateSessionToken($request);
        $this->pageService->releaseLock($page, $sessionToken);

        return response()->json(['data' => ['locked' => false]]);
    }

    public function saveDocument(Page $page, SaveDraftRequest $request): JsonResponse
    {
        $this->assertLock($page, (string) $request->input('session_token'));

        $kind = $request->input('kind') === 'manual' ? VersionKind::Manual : VersionKind::Auto;
        $updated = $this->pageService->saveDraft(
            $page,
            $request->input('document'),
            $request->user(),
            $kind,
            $request->input('label'),
        );

        return response()->json([
            'data' => [
                'saved' => true,
                'savedAt' => $updated->updated_at?->toIso8601String(),
                'versionId' => $updated->current_version_id,
                'title' => $updated->title,
            ],
        ]);
    }

    public function publish(Page $page): JsonResponse
    {
        $published = $this->pageService->publish($page, request()->user());

        return response()->json([
            'data' => [
                'published' => true,
                'publishedAt' => $published->published_at?->toIso8601String(),
                'publicUrl' => $published->publicUrl(),
            ],
        ]);
    }

    private function assertLock(Page $page, string $sessionToken): void
    {
        $lock = $page->editingLock;
        if ($lock !== null && ! $lock->isExpired() && $lock->session_token !== $sessionToken) {
            abort(response()->json([
                'error' => [
                    'code' => 'LOCKED',
                    'message' => 'Страницу редактирует другой администратор.',
                ],
            ], 409));
        }
    }

    private function validateSessionToken(Request $request): string
    {
        $validated = Validator::make($request->all(), [
            'session_token' => ['required', 'string', 'max:64'],
        ])->validate();

        return (string) $validated['session_token'];
    }
}
