<?php

namespace App\Services;

use App\Models\Page;
use App\Models\PagePublication;
use App\Models\PageVersion;
use App\Models\User;
use App\PageStatus;
use App\Support\PageDocument;
use App\VersionKind;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

final class PageService
{
    private const VERSION_CREATE_ATTEMPTS = 5;

    public function __construct(
        private AuditService $audit,
        private QrService $qrService,
    ) {}

    /** @param array<string, mixed> $data */
    public function create(array $data, User $user): Page
    {
        return DB::transaction(function () use ($data, $user): Page {
            $document = PageDocument::normalize($data['document'] ?? PageDocument::empty($data['editor_mode'] ?? 'sections', $data['title'] ?? 'Новая страница'));
            $templateId = isset($data['template_id']) ? (int) $data['template_id'] : null;

            $page = Page::create([
                'public_id' => $this->uniqueToken('public_id', 10),
                'qr_token' => $this->uniqueToken('qr_token', 12),
                'title' => $data['title'] ?? 'Новая страница',
                'description' => $data['description'] ?? null,
                'status' => PageStatus::Draft,
                'editor_mode' => $document['mode'],
                'draft_document' => $document,
                'template_id' => $templateId,
                'created_by' => $user->id,
                'updated_by' => $user->id,
                'last_editor_id' => $user->id,
                'is_demo' => (bool) ($data['is_demo'] ?? false),
            ]);

            $version = $this->createVersion($page, $document, VersionKind::Manual, $user, 'Создание страницы');
            $page->current_version_id = $version->id;
            $page->save();
            $this->qrService->createForPage($page);

            $this->audit->log('page.created', Page::class, $page->id, 'Создана страница «'.$page->title.'»');

            return $page;
        });
    }

    /** @param array<string, mixed> $document */
    public function saveDraft(Page $page, array $document, User $user, VersionKind $kind = VersionKind::Auto, ?string $label = null): Page
    {
        return DB::transaction(function () use ($page, $document, $user, $kind, $label): Page {
            $normalized = PageDocument::normalize($document);

            $page->draft_document = $normalized;
            $page->editor_mode = $normalized['mode'];
            $page->title = $normalized['title'] ?: $page->title;
            $page->updated_by = $user->id;
            $page->last_editor_id = $user->id;
            $page->save();

            if ($kind !== VersionKind::Auto) {
                $version = $this->createVersion($page, $normalized, $kind, $user, $label);
                $page->current_version_id = $version->id;
                $page->save();
            }

            return $page;
        });
    }

    public function publish(Page $page, User $user): Page
    {
        return DB::transaction(function () use ($page, $user): Page {
            $document = PageDocument::normalize($page->draft_document);
            $version = $this->createVersion($page, $document, VersionKind::Publish, $user, 'Публикация');

            $page->published_document = $document;
            $page->published_version_id = $version->id;
            $page->current_version_id = $version->id;
            $page->status = PageStatus::Published;
            $page->published_at = now();
            $page->published_by = $user->id;
            $page->updated_by = $user->id;
            $page->last_editor_id = $user->id;
            $page->title = $document['title'] ?: $page->title;
            $page->save();

            PagePublication::create([
                'page_id' => $page->id,
                'version_id' => $version->id,
                'published_by' => $user->id,
                'action' => 'published',
                'document_snapshot' => $document,
            ]);

            $this->audit->log('page.published', Page::class, $page->id, 'Опубликована страница «'.$page->title.'»');

            return $page;
        });
    }

    public function changeStatus(Page $page, PageStatus $status, User $user): Page
    {
        if ($status === PageStatus::Published) {
            throw new InvalidArgumentException('Перевод в published возможен только явной публикацией.');
        }

        return DB::transaction(function () use ($page, $status, $user): Page {
            $page->status = $status;
            $page->updated_by = $user->id;
            if ($status === PageStatus::Archived) {
                $page->archived_at = now();
            } elseif ($page->archived_at !== null) {
                $page->archived_at = null;
            }
            $page->save();

            PagePublication::create([
                'page_id' => $page->id,
                'version_id' => $page->published_version_id,
                'published_by' => $user->id,
                'action' => $status->value,
            ]);

            $this->audit->log('page.status_changed', Page::class, $page->id, 'Статус страницы «'.$page->title.'»: '.$status->label());

            return $page;
        });
    }

    /** @param array<string, mixed> $document */
    public function createVersion(Page $page, array $document, VersionKind $kind, User $user, ?string $label = null): PageVersion
    {
        return DB::transaction(function () use ($page, $document, $kind, $user, $label): PageVersion {
            for ($attempt = 0; $attempt < self::VERSION_CREATE_ATTEMPTS; $attempt++) {
                DB::table('pages')->where('id', $page->id)->lockForUpdate()->first();

                $number = (int) (PageVersion::query()->where('page_id', $page->id)->max('number') ?? 0) + 1;

                try {
                    return PageVersion::create([
                        'page_id' => $page->id,
                        'number' => $number,
                        'kind' => $kind,
                        'label' => $label,
                        'document' => $document,
                        'created_by' => $user->id,
                    ]);
                } catch (QueryException $exception) {
                    if (! $this->isDuplicateVersionNumber($exception) || $attempt === self::VERSION_CREATE_ATTEMPTS - 1) {
                        throw $exception;
                    }
                }
            }

            throw new \RuntimeException('Не удалось создать версию страницы.');
        });
    }

    public function restoreVersion(Page $page, PageVersion $version, User $user): Page
    {
        $page = $this->saveDraft($page, $version->document, $user, VersionKind::Restore, 'Восстановление версии #'.$version->number);
        $this->audit->log('page.version_restored', Page::class, $page->id, 'Восстановлена версия #'.$version->number);

        return $page;
    }

    public function duplicate(Page $page, User $user): Page
    {
        $copy = $this->create([
            'title' => $page->title.' (копия)',
            'description' => $page->description,
            'editor_mode' => $page->editor_mode,
            'document' => $page->draft_document,
            'template_id' => $page->template_id,
        ], $user);

        $this->audit->log('page.duplicated', Page::class, $copy->id, 'Дублирована страница «'.$page->title.'»');

        return $copy;
    }

    public function softDelete(Page $page, User $user): void
    {
        $page->delete();
        $this->audit->log('page.deleted', Page::class, $page->id, 'Удалена страница «'.$page->title.'»');
    }

    public function restore(Page $page, User $user): void
    {
        $page->restore();
        $this->audit->log('page.restored', Page::class, $page->id, 'Восстановлена страница «'.$page->title.'»');
    }

    public function acquireLock(Page $page, User $user, string $sessionToken): bool
    {
        $lock = $page->editingLock()->first();
        if ($lock !== null && ! $lock->isExpired()) {
            if ($lock->user_id !== $user->id || $lock->session_token !== $sessionToken) {
                return false;
            }

            $lock->expires_at = now()->addMinutes(5);
            $lock->save();

            return true;
        }

        if ($lock !== null) {
            $lock->delete();
        }

        $page->editingLock()->create([
            'user_id' => $user->id,
            'session_token' => $sessionToken,
            'expires_at' => now()->addMinutes(5),
        ]);

        return true;
    }

    public function heartbeat(Page $page, User $user, string $sessionToken): bool
    {
        $lock = $page->editingLock()->first();
        if ($lock === null
            || $lock->session_token !== $sessionToken
            || $lock->user_id !== $user->id
            || $lock->isExpired()) {
            return false;
        }

        $lock->expires_at = now()->addMinutes(5);
        $lock->save();

        return true;
    }

    public function releaseLock(Page $page, string $sessionToken, ?User $user = null): void
    {
        $query = $page->editingLock()->where('session_token', $sessionToken);
        if ($user !== null) {
            $query->where('user_id', $user->id);
        }

        $query->delete();
    }

    private function isDuplicateVersionNumber(QueryException $exception): bool
    {
        $message = strtolower($exception->getMessage());

        return str_contains($message, 'page_versions')
            && (str_contains($message, 'unique') || str_contains($message, 'duplicate'));
    }

    private function uniqueToken(string $column, int $length): string
    {
        do {
            $token = Str::lower(Str::random($length));
        } while (Page::withTrashed()->where($column, $token)->exists());

        return $token;
    }
}
