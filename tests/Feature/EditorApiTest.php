<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\User;
use App\PageStatus;
use App\Support\PageDocument;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

final class EditorApiTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_unauthenticated_api_request_returns_401_json_error(): void
    {
        $page = Page::factory()->create();

        $response = $this->getJson(route('api.v1.admin.pages.editor.document', $page));

        $response->assertUnauthorized();
        $response->assertJsonPath('error.code', 'UNAUTHENTICATED');
    }

    public function test_lock_endpoint_returns_422_for_missing_session_token(): void
    {
        $page = Page::factory()->create();
        $admin = User::factory()->create();

        $response = $this->actingAs($admin)->postJson(
            route('api.v1.admin.pages.editor.lock', $page),
            [],
        );

        $response->assertUnprocessable();
        $response->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $response->assertJsonStructure(['error' => ['code', 'message', 'details' => ['session_token']]]);
    }

    public function test_second_editor_cannot_acquire_an_active_lock(): void
    {
        $page = Page::factory()->create();
        $first = User::factory()->create();
        $second = User::factory()->create();

        $this->actingAs($first)->postJson(
            route('api.v1.admin.pages.editor.lock', $page),
            ['session_token' => 'session-first'],
        )->assertOk()->assertJsonPath('data.locked', true);

        $response = $this->actingAs($second)->postJson(
            route('api.v1.admin.pages.editor.lock', $page),
            ['session_token' => 'session-second'],
        );

        $response->assertConflict();
        $response->assertJsonPath('error.code', 'LOCKED');
    }

    public function test_lock_holder_can_heartbeat_and_release_the_lock(): void
    {
        $page = Page::factory()->create();
        $admin = User::factory()->create();
        $this->actingAs($admin)->postJson(
            route('api.v1.admin.pages.editor.lock', $page),
            ['session_token' => 'session-1'],
        )->assertOk();

        $this->actingAs($admin)->postJson(
            route('api.v1.admin.pages.editor.heartbeat', $page),
            ['session_token' => 'session-1'],
        )->assertOk()->assertJsonPath('data.locked', true);

        $this->actingAs($admin)->deleteJson(
            route('api.v1.admin.pages.editor.unlock', $page),
            ['session_token' => 'session-1'],
        )->assertOk()->assertJsonPath('data.locked', false);

        $this->assertDatabaseCount('editing_locks', 0);
    }

    public function test_other_editor_cannot_save_a_document_while_lock_is_held(): void
    {
        $page = Page::factory()->create();
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $document = PageDocument::empty();

        $this->actingAs($owner)->postJson(
            route('api.v1.admin.pages.editor.lock', $page),
            ['session_token' => 'owner-session'],
        )->assertOk();

        $response = $this->actingAs($other)->putJson(
            route('api.v1.admin.pages.editor.save', $page),
            [
                'session_token' => 'other-session',
                'document' => $document,
                'kind' => 'auto',
            ],
        );

        $response->assertConflict();
        $response->assertJsonPath('error.code', 'LOCKED');
    }

    public function test_saving_a_manual_version_sanitizes_rich_text_and_appends_a_version(): void
    {
        $page = Page::factory()->create();
        $admin = User::factory()->create();
        $document = PageDocument::empty('sections', 'Обновлённая страница');
        $document['nodes'][0]['children'][] = [
            'type' => 'text',
            'props' => ['html' => '<p>Безопасно<script>alert(1)</script></p>'],
        ];

        $this->actingAs($admin)->postJson(
            route('api.v1.admin.pages.editor.lock', $page),
            ['session_token' => 'save-session'],
        )->assertOk();

        $response = $this->actingAs($admin)->putJson(
            route('api.v1.admin.pages.editor.save', $page),
            [
                'session_token' => 'save-session',
                'document' => $document,
                'kind' => 'manual',
                'label' => 'Проверка версии',
            ],
        );

        $response->assertOk();
        $response->assertJsonPath('data.saved', true);
        $response->assertJsonPath('data.title', 'Обновлённая страница');

        $fresh = $page->fresh();
        $html = $fresh->draft_document['nodes'][0]['children'][0]['props']['html'];
        $this->assertStringNotContainsString('<script', $html);
        $this->assertDatabaseHas('page_versions', [
            'page_id' => $page->id,
            'kind' => 'manual',
            'label' => 'Проверка версии',
        ]);
        $this->assertSame(2, (int) $fresh->versions()->count());
    }

    public function test_publish_endpoint_changes_status_and_returns_permanent_public_url(): void
    {
        $page = Page::factory()->create(['status' => PageStatus::Draft]);
        $admin = User::factory()->create();

        $response = $this->actingAs($admin)->postJson(
            route('api.v1.admin.pages.editor.publish', $page),
        );

        $response->assertOk();
        $response->assertJsonPath('data.published', true);
        $response->assertJsonPath('data.publicUrl', $page->publicUrl());

        $fresh = $page->fresh();
        $this->assertSame(PageStatus::Published, $fresh->statusEnum());
        $this->assertNotNull($fresh->published_document);
        $this->assertDatabaseHas('page_publications', [
            'page_id' => $page->id,
            'action' => 'published',
        ]);
    }
}
