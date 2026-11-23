<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Page;
use App\PageStatus;
use App\Support\PageDocument;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

final class PublicPageTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_home_and_catalog_render_successfully(): void
    {
        $this->get(route('home'))->assertOk()->assertSee('QR');
        $this->get(route('catalog'))->assertOk();
    }

    public function test_catalog_excludes_drafts_and_demo_pages(): void
    {
        $category = Category::factory()->create(['name' => 'Кафедра тестирования']);
        $published = Page::factory()->published()->create(['title' => 'Открытая страница']);
        $published->categories()->attach($category);
        Page::factory()->create(['title' => 'Черновик страницы']);
        Page::factory()->published()->demo()->create(['title' => 'Демо страница']);

        $response = $this->get(route('catalog'));

        $response->assertOk();
        $response->assertSee('Открытая страница');
        $response->assertSee('Кафедра тестирования');
        $response->assertDontSee('Черновик страницы');
        $response->assertDontSee('Демо страница');
    }

    public function test_published_page_renders_and_records_a_view(): void
    {
        $page = Page::factory()->published()->create(['title' => 'Приёмная комиссия']);

        $response = $this
            ->withCookie('qr_visitor', 'visitor-public-1')
            ->withServerVariables(['REMOTE_ADDR' => '203.0.113.41'])
            ->get(route('public.page', $page->public_id));

        $response->assertOk();
        $response->assertSee('Приёмная комиссия');
        $this->assertSame(1, (int) $page->fresh()->views_count);
        $this->assertDatabaseCount('page_views', 1);
    }

    public function test_unpublished_page_returns_404(): void
    {
        $page = Page::factory()->create(['status' => PageStatus::Draft]);

        $this->get(route('public.page', $page->public_id))->assertNotFound();
    }

    public function test_page_does_not_render_raw_script_from_rich_text(): void
    {
        $document = PageDocument::empty('sections', 'Безопасная страница');
        $document['nodes'][0]['children'][] = [
            'type' => 'text',
            'props' => ['html' => '<p>Разрешённый текст<script>alert(1)</script></p>'],
        ];
        $page = Page::factory()->create([
            'title' => 'Безопасная страница',
            'status' => PageStatus::Published,
            'published_document' => $document,
            'published_at' => now(),
        ]);

        $response = $this->get(route('public.page', $page->public_id));

        $response->assertOk();
        $response->assertSee('Разрешённый текст');
        $response->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_sitemap_includes_only_catalog_visible_pages(): void
    {
        $visible = Page::factory()->published()->create(['title' => 'Видимая страница']);
        Page::factory()->create(['title' => 'Скрытая страница']);
        Page::factory()->published()->demo()->create(['title' => 'Демо страница']);

        $response = $this->get(route('sitemap'));

        $response->assertOk();
        $response->assertSee($visible->publicUrl());
        $response->assertDontSee('Скрытая страница');
        $response->assertDontSee('Демо страница');
    }

    public function test_robots_txt_disallows_admin_and_qr_redirects(): void
    {
        $this->get('/robots.txt')
            ->assertOk()
            ->assertSee('Disallow: /admin')
            ->assertSee('Disallow: /q/');
    }
}
