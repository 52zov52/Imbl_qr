<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\User;
use App\PageStatus;
use App\Services\PageService;
use App\Support\PageDocument;
use App\VersionKind;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

final class PageLifecycleTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_create_generates_immutable_tokens_and_a_qr_code(): void
    {
        $admin = User::factory()->create();
        $service = app(PageService::class);

        $page = $service->create([
            'title' => 'Новая страница',
            'editor_mode' => 'sections',
            'document' => PageDocument::empty('sections', 'Новая страница'),
        ], $admin);

        $this->assertSame(10, strlen($page->public_id));
        $this->assertSame(12, strlen($page->qr_token));
        $this->assertSame(PageStatus::Draft, $page->statusEnum());
        $this->assertModelExists($page->qrCode);
        $this->assertDatabaseHas('page_versions', [
            'page_id' => $page->id,
            'kind' => VersionKind::Manual->value,
            'number' => 1,
        ]);
    }

    public function test_draft_edits_do_not_change_the_published_snapshot_or_tokens(): void
    {
        $admin = User::factory()->create();
        $service = app(PageService::class);
        $page = $service->create([
            'title' => 'Исходная страница',
            'editor_mode' => 'sections',
            'document' => PageDocument::empty('sections', 'Исходная страница'),
        ], $admin);

        $published = $service->publish($page, $admin);
        $publishedSnapshot = $published->published_document;
        $publicId = $published->public_id;
        $qrToken = $published->qr_token;

        $draft = PageDocument::empty('sections', 'Изменённый черновик');
        $draft['nodes'][0]['children'][] = [
            'type' => 'text',
            'props' => ['content' => 'Новый текст'],
        ];
        $updated = $service->saveDraft($published, $draft, $admin, VersionKind::Auto);

        $this->assertSame($publicId, $updated->public_id);
        $this->assertSame($qrToken, $updated->qr_token);
        $this->assertSame($publishedSnapshot, $updated->published_document);
        $this->assertNotSame($publishedSnapshot, $updated->draft_document);
        $this->assertSame('Новый текст', $updated->draft_document['nodes'][0]['children'][0]['props']['content']);
    }

    public function test_publish_appends_a_version_and_a_publication_row(): void
    {
        $admin = User::factory()->create();
        $service = app(PageService::class);
        $page = $service->create([
            'title' => 'Страница',
            'editor_mode' => 'sections',
            'document' => PageDocument::empty(),
        ], $admin);

        $published = $service->publish($page, $admin);

        $this->assertSame(PageStatus::Published, $published->statusEnum());
        $this->assertNotNull($published->published_at);
        $this->assertSame($published->published_version_id, $published->current_version_id);
        $this->assertSame(2, (int) $published->versions()->count());
        $this->assertDatabaseHas('page_versions', [
            'page_id' => $page->id,
            'kind' => VersionKind::Publish->value,
        ]);
        $this->assertDatabaseHas('page_publications', [
            'page_id' => $page->id,
            'action' => 'published',
        ]);
    }

    public function test_status_change_does_not_erase_the_published_snapshot(): void
    {
        $admin = User::factory()->create();
        $service = app(PageService::class);
        $page = $service->create([
            'title' => 'Страница',
            'editor_mode' => 'sections',
            'document' => PageDocument::empty(),
        ], $admin);
        $service->publish($page, $admin);
        $snapshot = $page->fresh()->published_document;

        $updated = $service->changeStatus($page, PageStatus::Unpublished, $admin);

        $this->assertSame(PageStatus::Unpublished, $updated->statusEnum());
        $this->assertSame($snapshot, $updated->published_document);
        $this->assertNull($updated->archived_at);
    }

    public function test_duplicate_creates_new_tokens_and_an_independent_page(): void
    {
        $admin = User::factory()->create();
        $service = app(PageService::class);
        $page = $service->create([
            'title' => 'Оригинал',
            'editor_mode' => 'sections',
            'document' => PageDocument::empty(),
        ], $admin);

        $copy = $service->duplicate($page, $admin);

        $this->assertNotSame($page->id, $copy->id);
        $this->assertNotSame($page->public_id, $copy->public_id);
        $this->assertNotSame($page->qr_token, $copy->qr_token);
        $this->assertNotSame($page->qrCode->token, $copy->qrCode->token);
        $this->assertSame('Оригинал (копия)', $copy->title);
    }

    public function test_restoring_a_version_appends_a_restore_version(): void
    {
        $admin = User::factory()->create();
        $service = app(PageService::class);
        $page = $service->create([
            'title' => 'Страница',
            'editor_mode' => 'sections',
            'document' => PageDocument::empty(),
        ], $admin);
        $firstVersion = $page->versions()->firstOrFail();

        $restored = $service->restoreVersion($page, $firstVersion, $admin);

        $this->assertSame(2, (int) $restored->versions()->count());
        $this->assertDatabaseHas('page_versions', [
            'page_id' => $page->id,
            'kind' => VersionKind::Restore->value,
        ]);
    }

    public function test_soft_deleted_page_can_be_restored(): void
    {
        $admin = User::factory()->create();
        $service = app(PageService::class);
        $page = $service->create([
            'title' => 'Страница',
            'editor_mode' => 'sections',
            'document' => PageDocument::empty(),
        ], $admin);

        $service->softDelete($page, $admin);
        $this->assertSoftDeleted($page);

        $service->restore($page, $admin);
        $this->assertNotSoftDeleted($page->fresh());
    }

    public function test_sequential_saves_from_stale_page_instances_produce_unique_version_numbers(): void
    {
        $admin = User::factory()->create();
        $service = app(PageService::class);
        $page = $service->create([
            'title' => 'Страница',
            'editor_mode' => 'sections',
            'document' => PageDocument::empty(),
        ], $admin);

        $firstEditorInstance = Page::findOrFail($page->id);
        $secondEditorInstance = Page::findOrFail($page->id);

        $service->saveDraft($firstEditorInstance, PageDocument::empty('sections', 'Первая правка'), $admin, VersionKind::Manual, 'Первая');
        $service->saveDraft($secondEditorInstance, PageDocument::empty('sections', 'Вторая правка'), $admin, VersionKind::Manual, 'Вторая');

        $numbers = $page->versions()->orderBy('number')->pluck('number')
            ->map(fn (mixed $number): int => (int) $number)
            ->all();

        $this->assertSame([1, 2, 3], $numbers);
        $this->assertSame($numbers, array_values(array_unique($numbers)));
    }

    public function test_heartbeat_rejects_another_user_even_with_a_valid_session_token(): void
    {
        $page = Page::factory()->create();
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $service = app(PageService::class);

        $this->assertTrue($service->acquireLock($page, $owner, 'shared-session'));
        $this->assertFalse($service->heartbeat($page, $other, 'shared-session'));
        $this->assertTrue($service->heartbeat($page, $owner, 'shared-session'));
        $this->assertSame($owner->id, (int) $page->editingLock()->firstOrFail()->user_id);
    }

    public function test_release_lock_with_a_user_only_releases_that_users_lock(): void
    {
        $page = Page::factory()->create();
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $service = app(PageService::class);

        $service->acquireLock($page, $owner, 'owner-session');

        $service->releaseLock($page, 'owner-session', $other);
        $this->assertDatabaseHas('editing_locks', [
            'page_id' => $page->id,
            'user_id' => $owner->id,
            'session_token' => 'owner-session',
        ]);

        $service->releaseLock($page, 'owner-session', $owner);
        $this->assertDatabaseCount('editing_locks', 0);
    }

    public function test_page_policy_grants_duplicate_to_admins_and_force_delete_only_to_super_admins(): void
    {
        $page = Page::factory()->create();
        $admin = User::factory()->create();
        $superAdmin = User::factory()->superAdmin()->create();

        $this->assertTrue(Gate::forUser($admin)->allows('duplicate', $page));
        $this->assertFalse(Gate::forUser($admin)->allows('forceDelete', $page));
        $this->assertTrue(Gate::forUser($superAdmin)->allows('forceDelete', $page));
    }
}
