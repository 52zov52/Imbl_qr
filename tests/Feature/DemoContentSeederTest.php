<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\PageTemplate;
use App\Models\Tag;
use App\Support\PageDocument;
use App\Support\PageTemplateDesigns;
use Database\Seeders\DemoContentSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

final class DemoContentSeederTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_seeding_twice_creates_six_normalized_system_designs_and_leaves_user_templates_alone(): void
    {
        $userTemplate = PageTemplate::factory()->create([
            'slug' => 'user-custom-template',
            'name' => 'Мой пользовательский шаблон',
            'is_system' => false,
            'is_active' => false,
            'document' => PageDocument::empty('canvas', 'Мой пользовательский шаблон'),
        ]);
        $originalDocument = $userTemplate->document;

        $this->seed(DemoContentSeeder::class);
        $this->seed(DemoContentSeeder::class);

        $this->assertSame(6, PageTemplate::query()->where('is_system', true)->count());
        $this->assertSame(7, PageTemplate::query()->count());

        foreach (PageTemplateDesigns::all() as $slug => $definition) {
            $template = PageTemplate::query()->where('slug', $slug)->firstOrFail();

            $this->assertTrue((bool) $template->is_system);
            $this->assertTrue((bool) $template->is_active);
            $this->assertSame($definition['name'], $template->name);
            $this->assertSame($definition['description'], $template->description);
            $this->assertSame($definition['category'], $template->category);
            $this->assertSame($definition['preview_path'], $template->preview_path);
            // Eloquent's JSON cast stores whole floats as ints; compare the
            // document structurally instead of by PHP type identity.
            $this->assertEquals(PageTemplateDesigns::document($slug), $template->document);
            $this->assertEquals(PageDocument::normalize($template->document), $template->document);
        }

        $freshUserTemplate = $userTemplate->fresh();
        $this->assertSame('Мой пользовательский шаблон', $freshUserTemplate->name);
        $this->assertFalse((bool) $freshUserTemplate->is_system);
        $this->assertFalse((bool) $freshUserTemplate->is_active);
        $this->assertEquals($originalDocument, $freshUserTemplate->document);
    }

    public function test_seeding_does_not_overwrite_a_user_template_with_a_colliding_slug(): void
    {
        $userTemplate = PageTemplate::factory()->create([
            'slug' => 'info',
            'name' => 'Пользовательский шаблон info',
            'is_system' => false,
            'is_active' => false,
            'document' => PageDocument::empty('canvas', 'Пользовательский шаблон info'),
        ]);

        $this->seed(DemoContentSeeder::class);
        $this->seed(DemoContentSeeder::class);

        $fresh = $userTemplate->fresh();
        $this->assertSame('Пользовательский шаблон info', $fresh->name);
        $this->assertFalse((bool) $fresh->is_system);
        $this->assertFalse((bool) $fresh->is_active);
        $this->assertSame(5, PageTemplate::query()->where('is_system', true)->count());
    }

    public function test_seeding_outside_local_and_testing_does_not_create_demo_admins(): void
    {
        $originalEnvironment = app()->environment();
        app()->detectEnvironment(fn () => 'production');

        try {
            (new DemoContentSeeder)->run();

            $this->assertDatabaseMissing('users', ['email' => 'superadmin@iubip.local']);
            $this->assertDatabaseMissing('users', ['email' => 'admin@iubip.local']);
            $this->assertSame(4, Category::query()->count());
            $this->assertSame(4, Tag::query()->count());
            $this->assertSame(6, PageTemplate::query()->where('is_system', true)->count());
        } finally {
            app()->detectEnvironment(fn () => $originalEnvironment);
        }
    }
}
