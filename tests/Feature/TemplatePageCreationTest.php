<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\PageTemplate;
use App\Models\User;
use App\PageStatus;
use App\Policies\PageTemplatePolicy;
use App\Support\PageDocument;
use App\Support\PageTemplateDesigns;
use Database\Seeders\DemoContentSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class TemplatePageCreationTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Gate::policy(PageTemplate::class, PageTemplatePolicy::class);
    }

    /** @return array<string, array{0: string}> */
    public static function designSlugs(): array
    {
        return [
            'blank' => ['blank'],
            'info' => ['info'],
            'contacts' => ['contacts'],
            'announcement' => ['announcement'],
            'gallery' => ['gallery'],
            'academic' => ['academic'],
        ];
    }

    public function test_create_screen_shows_only_active_designs_with_metadata_and_previews(): void
    {
        $this->seed(DemoContentSeeder::class);
        PageTemplate::factory()->create([
            'name' => 'Скрытый черновик шаблона',
            'is_active' => false,
        ]);

        $response = $this->actingAs($this->admin())->get(route('admin.pages.create'));
        $response->assertOk();

        foreach (PageTemplateDesigns::all() as $definition) {
            $response->assertSee($definition['name']);
            $response->assertSee($definition['category']);
            $response->assertSee($definition['description']);
            $response->assertSee($definition['preview_path'], false);
        }

        $response->assertSee('Без шаблона')
            ->assertSee('Секции')
            ->assertDontSee('Скрытый черновик шаблона');
    }

    #[DataProvider('designSlugs')]
    public function test_creating_a_page_from_each_design_stores_a_complete_document(string $slug): void
    {
        $this->seed(DemoContentSeeder::class);
        $template = $this->templateFor($slug);
        $admin = $this->admin();
        $title = 'Страница «'.PageTemplateDesigns::all()[$slug]['name'].'»';
        $description = 'Описание страницы '.$slug;

        $this->actingAs($admin)->post(route('admin.pages.store'), [
            'title' => $title,
            'description' => $description,
            'editor_mode' => 'canvas',
            'template_id' => $template->id,
        ])->assertRedirect();

        $page = Page::query()->where('title', $title)->firstOrFail();
        $expected = PageTemplateDesigns::document($slug);
        $expected['title'] = $title;
        $expected['seo']['title'] = $title;
        $expected['seo']['description'] = $description;

        // Normalized numeric values are floats; the JSON cast may return ints.
        $this->assertEquals($expected, $page->fresh()->draft_document);
        $this->assertEquals(PageDocument::normalize($page->draft_document), $page->draft_document);
        $this->assertSame($template->id, (int) $page->template_id);
        $this->assertSame($expected['mode'], $page->editor_mode);
        $this->assertSame($title, $page->title);
        $this->assertSame($description, $page->description);
        $this->assertSame(10, strlen($page->public_id));
        $this->assertSame(12, strlen($page->qr_token));

        $this->actingAs($admin)->get(route('admin.pages.editor', $page))
            ->assertOk()
            ->assertSee($this->firstContentPhrase($expected));
    }

    public function test_creating_a_page_without_a_design_honors_editor_mode_and_rejects_a_document_field(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('admin.pages.store'), [
            'title' => 'Свободная страница',
            'description' => 'Без готового дизайна',
            'editor_mode' => 'canvas',
        ])->assertRedirect();

        $page = Page::query()->where('title', 'Свободная страница')->firstOrFail();
        $this->assertSame('canvas', $page->editor_mode);
        $this->assertSame('canvas', $page->draft_document['mode']);
        $this->assertSame(1, PageDocument::nodeCount($page->draft_document));
        $this->assertNull($page->template_id);

        $this->actingAs($admin)->post(route('admin.pages.store'), [
            'title' => 'Страница с подменой документа',
            'editor_mode' => 'sections',
            'document' => PageDocument::empty('sections', 'Подмена'),
        ])->assertSessionHasErrors('document');

        $this->assertSame(1, Page::query()->count());
    }

    public function test_inactive_design_cannot_be_used_to_create_a_page(): void
    {
        $this->seed(DemoContentSeeder::class);
        $template = $this->templateFor('info');
        $template->is_active = false;
        $template->save();

        $this->actingAs($this->admin())->post(route('admin.pages.store'), [
            'title' => 'Неактивный шаблон',
            'editor_mode' => 'sections',
            'template_id' => $template->id,
        ])->assertSessionHasErrors('template_id');

        $this->assertSame(0, Page::query()->count());
    }

    public function test_repeated_web_publish_keeps_tokens_and_the_snapshot(): void
    {
        $this->seed(DemoContentSeeder::class);
        $template = $this->templateFor('gallery');
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('admin.pages.store'), [
            'title' => 'Галерея университета',
            'description' => 'Фотографии кампуса',
            'editor_mode' => 'sections',
            'template_id' => $template->id,
        ])->assertRedirect();

        $page = Page::query()->where('title', 'Галерея университета')->firstOrFail();
        $publicId = $page->public_id;
        $qrToken = $page->qr_token;

        $this->actingAs($admin)->post(route('admin.pages.publish', $page))->assertRedirect();
        $this->actingAs($admin)->post(route('admin.pages.publish', $page))->assertRedirect();

        $fresh = $page->fresh();
        $this->assertSame($publicId, $fresh->public_id);
        $this->assertSame($qrToken, $fresh->qr_token);
        $this->assertSame(PageStatus::Published, $fresh->statusEnum());
        $this->assertEquals($fresh->draft_document, $fresh->published_document);
    }

    public function test_web_publish_is_blocked_by_an_active_lock_owned_by_another_user(): void
    {
        $page = Page::factory()->create(['status' => PageStatus::Draft]);
        $owner = User::factory()->create();
        $admin = $this->admin();

        $this->actingAs($owner)->postJson(
            route('api.v1.admin.pages.editor.lock', $page),
            ['session_token' => 'other-user-lock'],
        )->assertOk();

        $this->actingAs($admin)->post(route('admin.pages.publish', $page))
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame(PageStatus::Draft, $page->fresh()->statusEnum());
        $this->assertDatabaseCount('page_publications', 0);
    }

    public function test_unlock_beacon_releases_a_lock_and_the_delete_route_still_exists(): void
    {
        $page = Page::factory()->create();
        $admin = $this->admin();

        $this->actingAs($admin)->postJson(
            route('api.v1.admin.pages.editor.lock', $page),
            ['session_token' => 'beacon-session'],
        )->assertOk();

        $this->post(route('api.v1.admin.pages.editor.unlock-beacon', $page), [
            'session_token' => 'beacon-session',
        ])->assertOk()->assertJsonPath('data.locked', false);

        $this->assertDatabaseCount('editing_locks', 0);
        $this->assertTrue(Route::has('api.v1.admin.pages.editor.unlock'));
    }

    private function admin(): User
    {
        return User::factory()->create();
    }

    private function templateFor(string $slug): PageTemplate
    {
        return PageTemplate::query()->where('slug', $slug)->firstOrFail();
    }

    /** @param array<string, mixed> $document */
    private function firstContentPhrase(array $document): string
    {
        $phrase = '';
        $walk = function (array $nodes) use (&$walk, &$phrase): void {
            foreach ($nodes as $node) {
                if ($phrase !== '') {
                    return;
                }
                foreach (['content', 'html', 'title', 'text'] as $key) {
                    $value = $node['props'][$key] ?? null;
                    if (is_string($value) && trim(strip_tags($value)) !== '') {
                        $phrase = trim(strip_tags($value));

                        return;
                    }
                }
                $walk($node['children']);
            }
        };
        $walk($document['nodes']);

        return $phrase !== '' ? mb_substr($phrase, 0, 40) : (string) $document['title'];
    }
}
