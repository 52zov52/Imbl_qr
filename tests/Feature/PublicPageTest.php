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

    public function test_home_offers_admin_login_without_technical_qr_explainer(): void
    {
        $response = $this->get(route('home'));

        $response->assertOk();
        $response->assertSee(route('admin.login'), false);
        $response->assertSee('Вход для администрации');
        $response->assertDontSee('Постоянный QR-код страницы');
        $response->assertDontSee('/q/{token}');
        $response->assertDontSee('→ /p/{public_id}');
        $response->assertDontSee('hero__qr', false);
    }

    public function test_home_uses_official_university_logo(): void
    {
        $logoPath = 'images/branding/university-logo.svg';

        $this->assertFileExists(public_path($logoPath));

        $response = $this->get(route('home'));

        $response->assertOk();
        $response->assertSee(asset($logoPath), false);
        $response->assertDontSee('>ЮУ<', false);
    }

    public function test_home_shows_only_the_sambek_highlands_tag(): void
    {
        $category = Category::factory()->create(['name' => 'Устаревшая категория']);
        $page = Page::factory()->published()->create(['title' => 'Страница с категорией']);
        $page->categories()->attach($category);

        $response = $this->get(route('home'));

        $response->assertOk();
        $response->assertSee('Самбекские высоты');
        $response->assertDontSee('Устаревшая категория');
        $response->assertDontSee('class="chip"', false);
        $response->assertDontSee('class="tag">', false);
    }

    public function test_home_contains_no_em_dashes(): void
    {
        $response = $this->get(route('home'));

        $response->assertOk();
        $response->assertDontSee('—', false);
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

    public function test_published_page_without_a_snapshot_returns_404_instead_of_rendering_draft(): void
    {
        $draft = PageDocument::empty('sections', 'Черновик без публикации');
        $draft['nodes'][0]['children'][] = [
            'type' => 'text',
            'props' => ['content' => 'Секретный черновик'],
        ];
        $page = Page::factory()->create([
            'title' => 'Опубликованная страница без снимка',
            'status' => PageStatus::Published,
            'published_document' => null,
            'draft_document' => $draft,
            'published_at' => now(),
        ]);

        $response = $this->get(route('public.page', $page->public_id));

        $response->assertNotFound();
        $response->assertDontSee('Секретный черновик');
        $this->assertSame(0, (int) $page->fresh()->views_count);
    }

    public function test_catalog_shows_an_escaped_flashed_warning(): void
    {
        $warning = 'Страница временно недоступна. QR-код остаётся прежним. <script>alert(1)</script>';

        $response = $this->withSession(['warning' => $warning])->get(route('catalog'));

        $response->assertOk();
        $response->assertSee('Страница временно недоступна. QR-код остаётся прежним.');
        $response->assertSee('role="alert"', false);
        $response->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_page_shows_an_escaped_flashed_status(): void
    {
        $page = Page::factory()->published()->create();
        $status = 'Флеш-сообщение для проверки <b>не HTML</b>';

        $response = $this->withSession(['status' => $status])->get(route('public.page', $page->public_id));

        $response->assertOk();
        $response->assertSee('Флеш-сообщение для проверки');
        $response->assertSee('public-flash--status', false);
        $response->assertDontSee('<b>не HTML</b>', false);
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

    public function test_public_pages_use_memorial_branding_and_concrete_copy(): void
    {
        $home = $this->get(route('home'));

        $home->assertOk()
            ->assertSee('Книга памяти: Символы Победы')
            ->assertSee('images/victory/sambek-monument.jpg', false)
            ->assertSee('images/victory/victory-banner.jpg', false)
            ->assertSee('images/victory/st-george-ribbon.svg', false)
            ->assertDontSee('QR-space')
            ->assertDontSee('Southern University')
            ->assertDontSee('Каталог в цифрах')
            ->assertDontSee('без лишнего шума')
            ->assertDontSee('Три шага от QR-кода')
            ->assertDontSee('Каталог страниц о мемориале')
            ->assertDontSee('Отсканируйте QR-код или найдите материал по названию')
            ->assertDontSee('Три изображения, которые задают оформление проекта')
            ->assertSee('Мемориал «Самбекские высоты», Таганрог')
            ->assertDontSee('Изменение страницы не меняет её адрес')
            ->assertDontSee('hero__badge--bottom', false);

        $catalog = $this->get(route('catalog'));

        $catalog->assertOk()
            ->assertSee('Каталог страниц - Книга памяти: Символы Победы')
            ->assertDontSee('QR-space')
            ->assertDontSee('Southern University');
    }
}
