<?php

namespace Tests\Feature;

use App\Models\User;
use App\PageStatus;
use App\Services\PageService;
use App\Support\PageDocument;
use App\VersionKind;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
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
}
