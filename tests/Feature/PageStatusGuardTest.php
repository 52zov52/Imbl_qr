<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\User;
use App\PageStatus;
use App\Services\PageService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

final class PageStatusGuardTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_change_status_endpoint_cannot_publish_a_draft(): void
    {
        $admin = User::factory()->create();
        $page = Page::factory()->create(['status' => PageStatus::Draft]);
        $versionCount = $page->versions()->count();

        $this->actingAs($admin)
            ->post(route('admin.pages.status', $page), ['status' => PageStatus::Published->value])
            ->assertRedirect()
            ->assertSessionHas('error');

        $fresh = $page->fresh();
        $this->assertSame(PageStatus::Draft, $fresh->statusEnum());
        $this->assertNull($fresh->published_document);
        $this->assertSame($versionCount, $fresh->versions()->count());
        $this->assertDatabaseCount('page_publications', 0);
        $this->get($fresh->publicPath())->assertNotFound();
    }

    public function test_page_service_rejects_a_published_status_change(): void
    {
        $admin = User::factory()->create();
        $page = Page::factory()->create(['status' => PageStatus::Draft]);

        $this->expectException(InvalidArgumentException::class);

        app(PageService::class)->changeStatus($page, PageStatus::Published, $admin);
    }

    public function test_web_publish_is_blocked_by_an_active_lock_without_a_matching_session_token(): void
    {
        $admin = User::factory()->create();
        $page = Page::factory()->create(['status' => PageStatus::Draft]);
        $versionCount = $page->versions()->count();

        $this->actingAs($admin)->postJson(
            route('api.v1.admin.pages.editor.lock', $page),
            ['session_token' => 'editor-session'],
        )->assertOk();

        $this->actingAs($admin)
            ->post(route('admin.pages.publish', $page))
            ->assertRedirect()
            ->assertSessionHas('error');

        $fresh = $page->fresh();
        $this->assertSame(PageStatus::Draft, $fresh->statusEnum());
        $this->assertNull($fresh->published_document);
        $this->assertSame($versionCount, $fresh->versions()->count());
        $this->assertDatabaseCount('page_publications', 0);
    }

    public function test_web_publish_accepts_a_matching_active_lock_token(): void
    {
        $admin = User::factory()->create();
        $page = Page::factory()->create(['status' => PageStatus::Draft]);

        $this->actingAs($admin)->postJson(
            route('api.v1.admin.pages.editor.lock', $page),
            ['session_token' => 'editor-session'],
        )->assertOk();

        $this->actingAs($admin)
            ->post(route('admin.pages.publish', $page), ['session_token' => 'editor-session'])
            ->assertRedirect()
            ->assertSessionHas('status');

        $fresh = $page->fresh();
        $this->assertSame(PageStatus::Published, $fresh->statusEnum());
        $this->assertNotNull($fresh->published_document);
        $this->assertDatabaseHas('page_publications', [
            'page_id' => $page->id,
            'action' => 'published',
        ]);
    }
}
