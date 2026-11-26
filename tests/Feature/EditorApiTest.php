<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\User;
use App\PageStatus;
use App\Support\PageDocument;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Gate;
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

    public function test_second_tab_cannot_steal_an_active_lock_with_a_new_session_token(): void
    {
        $page = Page::factory()->create();
        $admin = User::factory()->create();

        $this->actingAs($admin)->postJson(
            route('api.v1.admin.pages.editor.lock', $page),
            ['session_token' => 'tab-a-session'],
        )->assertOk();

        $response = $this->actingAs($admin)->postJson(
            route('api.v1.admin.pages.editor.lock', $page),
            ['session_token' => 'tab-b-session'],
        );

        $response->assertConflict();
        $response->assertJsonPath('error.code', 'LOCKED');
        $this->assertDatabaseHas('editing_locks', [
            'page_id' => $page->id,
            'user_id' => $admin->id,
            'session_token' => 'tab-a-session',
        ]);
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

    public function test_save_without_an_active_lock_is_rejected_without_touching_the_draft(): void
    {
        $page = Page::factory()->create();
        $admin = User::factory()->create();
        $draftBefore = $page->fresh()->draft_document;

        $response = $this->actingAs($admin)->putJson(
            route('api.v1.admin.pages.editor.save', $page),
            [
                'session_token' => 'never-acquired',
                'document' => PageDocument::empty('sections', 'Не должно сохраниться'),
                'kind' => 'manual',
                'label' => 'Не должно сохраниться',
            ],
        );

        $response->assertConflict();
        $response->assertJsonPath('error.code', 'LOCK_LOST');
        $this->assertSame($draftBefore, $page->fresh()->draft_document);
        $this->assertDatabaseMissing('page_versions', [
            'page_id' => $page->id,
            'label' => 'Не должно сохраниться',
        ]);
    }

    public function test_publish_without_an_active_lock_is_rejected_without_changing_the_snapshot(): void
    {
        $page = Page::factory()->create(['status' => PageStatus::Draft]);
        $admin = User::factory()->create();
        $snapshotBefore = $page->fresh()->published_document;
        $versionCountBefore = $page->versions()->count();

        $response = $this->actingAs($admin)->postJson(
            route('api.v1.admin.pages.editor.publish', $page),
            ['session_token' => 'never-acquired'],
        );

        $response->assertConflict();
        $response->assertJsonPath('error.code', 'LOCK_LOST');
        $fresh = $page->fresh();
        $this->assertSame($snapshotBefore, $fresh->published_document);
        $this->assertSame($versionCountBefore, $fresh->versions()->count());
        $this->assertSame(PageStatus::Draft, $fresh->statusEnum());
        $this->assertDatabaseCount('page_publications', 0);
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
        $response->assertJsonPath(
            'data.versionNumber',
            $fresh->versions()->whereKey($fresh->current_version_id)->value('number'),
        );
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

        $this->actingAs($admin)->postJson(
            route('api.v1.admin.pages.editor.lock', $page),
            ['session_token' => 'publish-session'],
        )->assertOk();

        $response = $this->actingAs($admin)->postJson(
            route('api.v1.admin.pages.editor.publish', $page),
            ['session_token' => 'publish-session'],
        );

        $response->assertOk();
        $response->assertJsonPath('data.published', true);
        $response->assertJsonPath('data.publicUrl', $page->publicUrl());

        $fresh = $page->fresh();
        $response->assertJsonPath(
            'data.versionNumber',
            $fresh->versions()->whereKey($fresh->current_version_id)->value('number'),
        );
        $this->assertSame(PageStatus::Published, $fresh->statusEnum());
        $this->assertNotNull($fresh->published_document);
        $this->assertDatabaseHas('page_publications', [
            'page_id' => $page->id,
            'action' => 'published',
        ]);
    }

    public function test_publish_with_a_foreign_lock_returns_conflict_without_changing_the_snapshot_or_versions(): void
    {
        $page = Page::factory()->create(['status' => PageStatus::Draft]);
        $owner = User::factory()->create();
        $other = User::factory()->create();

        $this->actingAs($owner)->postJson(
            route('api.v1.admin.pages.editor.lock', $page),
            ['session_token' => 'owner-session'],
        )->assertOk();

        $snapshotBefore = $page->fresh()->published_document;
        $versionCountBefore = $page->versions()->count();

        $response = $this->actingAs($other)->postJson(
            route('api.v1.admin.pages.editor.publish', $page),
            ['session_token' => 'other-session'],
        );

        $response->assertConflict();
        $response->assertJsonPath('error.code', 'LOCKED');
        $response->assertJsonStructure(['error' => ['code', 'message', 'details']]);

        $fresh = $page->fresh();
        $this->assertSame($snapshotBefore, $fresh->published_document);
        $this->assertSame($versionCountBefore, $fresh->versions()->count());
        $this->assertSame(PageStatus::Draft, $fresh->statusEnum());
        $this->assertDatabaseCount('page_publications', 0);
    }

    public function test_publish_requires_a_session_token(): void
    {
        $page = Page::factory()->create(['status' => PageStatus::Draft]);
        $admin = User::factory()->create();

        $response = $this->actingAs($admin)->postJson(
            route('api.v1.admin.pages.editor.publish', $page),
            [],
        );

        $response->assertUnprocessable();
        $response->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $response->assertJsonStructure(['error' => ['code', 'message', 'details' => ['session_token']]]);
    }

    public function test_save_requires_a_session_token(): void
    {
        $page = Page::factory()->create();
        $admin = User::factory()->create();

        $response = $this->actingAs($admin)->putJson(
            route('api.v1.admin.pages.editor.save', $page),
            [
                'document' => PageDocument::empty(),
                'kind' => 'auto',
            ],
        );

        $response->assertUnprocessable();
        $response->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $response->assertJsonStructure(['error' => ['code', 'message', 'details' => ['session_token']]]);
    }

    public function test_save_rejects_more_than_five_hundred_top_level_nodes(): void
    {
        $page = Page::factory()->create();
        $admin = User::factory()->create();

        $response = $this->actingAs($admin)->putJson(
            route('api.v1.admin.pages.editor.save', $page),
            [
                'session_token' => 'save-session',
                'document' => ['nodes' => array_fill(0, 501, ['type' => 'text'])],
                'kind' => 'auto',
            ],
        );

        $response->assertUnprocessable();
        $response->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $response->assertJsonStructure(['error' => ['code', 'message', 'details' => ['document.nodes']]]);
    }

    public function test_heartbeat_with_a_valid_token_but_another_user_is_rejected(): void
    {
        $page = Page::factory()->create();
        $owner = User::factory()->create();
        $other = User::factory()->create();

        $this->actingAs($owner)->postJson(
            route('api.v1.admin.pages.editor.lock', $page),
            ['session_token' => 'session-1'],
        )->assertOk();

        $response = $this->actingAs($other)->postJson(
            route('api.v1.admin.pages.editor.heartbeat', $page),
            ['session_token' => 'session-1'],
        );

        $response->assertConflict();
        $response->assertJsonPath('error.code', 'LOCK_LOST');
        $response->assertJsonStructure(['error' => ['code', 'message', 'details']]);
        $this->assertSame($owner->id, (int) $page->editingLock()->firstOrFail()->user_id);
    }

    public function test_user_denied_by_page_policy_cannot_read_save_or_publish(): void
    {
        $page = Page::factory()->create(['status' => PageStatus::Draft]);
        $admin = User::factory()->create();
        Gate::before(fn (): bool => false);

        $this->actingAs($admin)->getJson(
            route('api.v1.admin.pages.editor.document', $page),
        )->assertForbidden()->assertJsonPath('error.code', 'FORBIDDEN');

        $this->actingAs($admin)->putJson(
            route('api.v1.admin.pages.editor.save', $page),
            [
                'session_token' => 'denied-session',
                'document' => PageDocument::empty(),
            ],
        )->assertForbidden()->assertJsonPath('error.code', 'FORBIDDEN');

        $this->actingAs($admin)->postJson(
            route('api.v1.admin.pages.editor.publish', $page),
            ['session_token' => 'denied-session'],
        )->assertForbidden()->assertJsonPath('error.code', 'FORBIDDEN');
    }

    public function test_get_document_returns_a_normalized_draft_and_does_not_change_tokens(): void
    {
        $page = Page::factory()->create();
        $admin = User::factory()->create();
        $raw = PageDocument::empty('sections', 'Документ');
        $raw['nodes'][0]['children'][] = [
            'id' => 'text-1',
            'type' => 'text',
            'props' => ['html' => '<p>Безопасно</p><script>alert(1)</script>'],
        ];
        $page->forceFill(['draft_document' => $raw])->save();
        $publicId = $page->public_id;
        $qrToken = $page->qr_token;
        $expectedDocument = json_decode((string) json_encode(PageDocument::normalize($raw)), true);

        $response = $this->actingAs($admin)->getJson(
            route('api.v1.admin.pages.editor.document', $page),
        );

        $response->assertOk();
        $response->assertJsonPath('data.document', $expectedDocument);
        $this->assertStringNotContainsString(
            '<script',
            (string) $response->json('data.document.nodes.0.children.0.props.html'),
        );

        $fresh = $page->fresh();
        $this->assertSame($publicId, $fresh->public_id);
        $this->assertSame($qrToken, $fresh->qr_token);
        $this->assertSame($raw, $fresh->draft_document);
    }
}
