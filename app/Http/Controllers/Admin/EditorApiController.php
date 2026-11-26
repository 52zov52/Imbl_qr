<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\PublishDraftRequest;
use App\Http\Requests\SaveDraftRequest;
use App\Models\Page;
use App\Models\User;
use App\Services\AuditService;
use App\Services\PageService;
use App\Support\PageDocument;
use App\VersionKind;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

final class EditorApiController extends Controller
{
    public function __construct(
        private PageService $pageService,
        private AuditService $audit,
    ) {}

    public function getDocument(Page $page): JsonResponse
    {
        $this->authorizePageAction('viewAny', Page::class);
        $this->authorizePageAction('view', $page);

        return response()->json([
            'data' => [
                'document' => PageDocument::normalize($page->draft_document),
                'versionId' => $page->current_version_id,
                'versionNumber' => $this->versionNumber($page),
                'updatedAt' => $page->updated_at?->toIso8601String(),
                'status' => $page->statusEnum()->value,
            ],
        ]);
    }

    public function acquireLock(Page $page, Request $request): JsonResponse
    {
        $this->authorizePageAction('update', $page);
        $user = $this->authenticatedUser($request);
        $sessionToken = $this->validateSessionToken($request);
        if (! $this->pageService->acquireLock($page, $user, $sessionToken)) {
            $this->lockConflict();
        }

        return response()->json(['data' => ['locked' => true, 'expiresAt' => now()->addMinutes(5)->toIso8601String()]]);
    }

    public function heartbeat(Page $page, Request $request): JsonResponse
    {
        $this->authorizePageAction('update', $page);
        $user = $this->authenticatedUser($request);
        $sessionToken = $this->validateSessionToken($request);
        if (! $this->pageService->heartbeat($page, $user, $sessionToken)) {
            abort(response()->json([
                'error' => [
                    'code' => 'LOCK_LOST',
                    'message' => 'Блокировка редактирования утеряна.',
                    'details' => [],
                ],
            ], 409));
        }

        return response()->json(['data' => ['locked' => true]]);
    }

    public function releaseLock(Page $page, Request $request): JsonResponse
    {
        $this->authorizePageAction('update', $page);
        $user = $this->authenticatedUser($request);
        $sessionToken = $this->validateSessionToken($request);
        $this->pageService->releaseLock($page, $sessionToken, $user);

        return response()->json(['data' => ['locked' => false]]);
    }

    public function saveDocument(Page $page, SaveDraftRequest $request): JsonResponse
    {
        $this->authorizePageAction('update', $page);
        $user = $this->authenticatedUser($request);
        $this->assertLock($page, $user, (string) $request->input('session_token'));

        $kind = $request->input('kind') === 'manual' ? VersionKind::Manual : VersionKind::Auto;
        $updated = $this->pageService->saveDraft(
            $page,
            $request->input('document'),
            $user,
            $kind,
            $request->input('label'),
        );

        return response()->json([
            'data' => [
                'saved' => true,
                'savedAt' => $updated->updated_at?->toIso8601String(),
                'versionId' => $updated->current_version_id,
                'versionNumber' => $this->versionNumber($updated),
                'title' => $updated->title,
            ],
        ]);
    }

    public function publish(PublishDraftRequest $request, Page $page): JsonResponse
    {
        $this->authorizePageAction('update', $page);
        $this->authorizePageAction('publish', $page);
        $user = $this->authenticatedUser($request);
        $this->assertLock($page, $user, (string) $request->input('session_token'));

        $published = $this->pageService->publish($page, $user);

        return response()->json([
            'data' => [
                'published' => true,
                'publishedAt' => $published->published_at?->toIso8601String(),
                'publicUrl' => $published->publicUrl(),
                'versionNumber' => $this->versionNumber($published),
            ],
        ]);
    }

    private function authorizePageAction(string $ability, Page|string $target): void
    {
        if (! Gate::allows($ability, $target)) {
            abort(response()->json([
                'error' => [
                    'code' => 'FORBIDDEN',
                    'message' => 'Недостаточно прав.',
                    'details' => ['ability' => $ability],
                ],
            ], 403));
        }
    }

    private function authenticatedUser(Request $request): User
    {
        $user = $request->user();
        if ($user === null) {
            abort(response()->json([
                'error' => [
                    'code' => 'UNAUTHENTICATED',
                    'message' => 'Требуется авторизация.',
                    'details' => [],
                ],
            ], 401));
        }

        return $user;
    }

    private function assertLock(Page $page, User $user, string $sessionToken): void
    {
        $lock = $page->editingLock()->first();
        if ($lock !== null
            && ! $lock->isExpired()
            && ($lock->session_token !== $sessionToken || $lock->user_id !== $user->id)) {
            $this->lockConflict();
        }
        if ($lock === null
            || $lock->isExpired()
            || $lock->session_token !== $sessionToken
            || $lock->user_id !== $user->id) {
            abort(response()->json([
                'error' => [
                    'code' => 'LOCK_LOST',
                    'message' => 'Блокировка редактирования утеряна. Обновите страницу.',
                    'details' => [],
                ],
            ], 409));
        }
    }

    private function lockConflict(): never
    {
        abort(response()->json([
            'error' => [
                'code' => 'LOCKED',
                'message' => 'Страницу редактирует другой администратор.',
                'details' => [],
            ],
        ], 409));
    }

    private function versionNumber(Page $page): ?int
    {
        if ($page->current_version_id === null) {
            return null;
        }
        $number = $page->versions()->whereKey($page->current_version_id)->value('number');

        return $number === null ? null : (int) $number;
    }

    private function validateSessionToken(Request $request): string
    {
        $validated = Validator::make($request->all(), [
            'session_token' => ['required', 'string', 'max:64'],
        ])->validate();

        return (string) $validated['session_token'];
    }
}
