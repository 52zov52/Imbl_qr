<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\PageTemplate;
use App\Models\User;
use App\Policies\PageTemplatePolicy;
use App\Support\PageDocument;
use App\UserRole;
use Database\Seeders\DemoContentSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class TemplateAccessTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Gate::policy(PageTemplate::class, PageTemplatePolicy::class);
    }

    /** @return array<string, array{0: UserRole}> */
    public static function adminRoles(): array
    {
        return [
            'admin' => [UserRole::Admin],
            'super_admin' => [UserRole::SuperAdmin],
        ];
    }

    public function test_admin_can_crud_user_templates_and_see_block_counts_and_previews(): void
    {
        $admin = User::factory()->create();
        $payload = $this->templatePayload();

        $this->actingAs($admin)->get(route('admin.templates.index'))->assertOk();
        $this->actingAs($admin)->get(route('admin.templates.create'))->assertOk();

        $this->actingAs($admin)->post(route('admin.templates.store'), $payload)->assertRedirect();

        $template = PageTemplate::query()->where('name', 'Шаблон администратора')->firstOrFail();
        $this->assertFalse((bool) $template->is_system);
        $this->assertTrue((bool) $template->is_active);
        $this->assertSame('/images/designs/gallery-1.svg', $template->preview_path);
        $this->assertSame('Базовые', $template->category);
        // Numeric style/canvas values are floats after normalization but may
        // come back as ints from the JSON column, so compare structurally.
        $this->assertEquals(PageDocument::normalize(json_decode($payload['document'], true)), $template->document);
        $this->assertEquals(PageDocument::normalize($template->document), $template->document);

        $this->actingAs($admin)->get(route('admin.templates.index'))
            ->assertOk()
            ->assertSee('/images/designs/gallery-1.svg', false)
            ->assertSee((string) PageDocument::nodeCount($template->document));

        $this->actingAs($admin)->get(route('admin.templates.edit', $template))
            ->assertOk()
            ->assertSee('Сохранить шаблон');

        $updatedPayload = $this->templatePayload([
            'name' => 'Обновлённый шаблон',
            'is_active' => 1,
        ]);
        $this->actingAs($admin)->put(route('admin.templates.update', $template), $updatedPayload)->assertRedirect();
        $this->assertSame('Обновлённый шаблон', $template->fresh()->name);

        $this->actingAs($admin)->delete(route('admin.templates.destroy', $template))->assertRedirect();
        $this->assertDatabaseMissing('page_templates', ['id' => $template->id]);
    }

    #[DataProvider('adminRoles')]
    public function test_system_templates_are_read_only_for_every_admin_role(UserRole $role): void
    {
        $this->seed(DemoContentSeeder::class);
        $template = PageTemplate::query()->where('slug', 'info')->firstOrFail();
        $user = User::factory()->create(['role' => $role]);
        $originalDocument = $template->document;

        $this->actingAs($user)->get(route('admin.templates.edit', $template))
            ->assertOk()
            ->assertDontSee('Сохранить шаблон')
            ->assertDontSee('Удалить шаблон');

        $this->actingAs($user)->put(
            route('admin.templates.update', $template),
            $this->templatePayload(['name' => 'Попытка перезаписи']),
        )->assertForbidden();

        $this->actingAs($user)->delete(route('admin.templates.destroy', $template))->assertForbidden();

        $fresh = $template->fresh();
        $this->assertSame('Информационная страница', $fresh->name);
        $this->assertEquals($originalDocument, $fresh->document);
    }

    #[DataProvider('adminRoles')]
    public function test_both_admin_roles_can_use_template_policies_but_system_templates_cannot_be_changed(UserRole $role): void
    {
        $user = User::factory()->create(['role' => $role]);
        $template = PageTemplate::factory()->create();
        $systemTemplate = PageTemplate::factory()->create(['is_system' => true]);

        foreach ([['viewAny', PageTemplate::class], ['view', $template], ['create', PageTemplate::class], ['update', $template], ['delete', $template]] as [$ability, $argument]) {
            $this->assertTrue(Gate::forUser($user)->allows($ability, $argument));
        }

        $this->assertFalse(Gate::forUser($user)->allows('update', $systemTemplate));
        $this->assertFalse(Gate::forUser($user)->allows('delete', $systemTemplate));
    }

    public function test_blocked_accounts_and_accounts_with_temporary_passwords_cannot_manage_templates(): void
    {
        $payload = $this->templatePayload();

        $blocked = User::factory()->blocked()->create();
        $this->actingAs($blocked)->get(route('admin.templates.index'))->assertRedirect(route('admin.login'));
        $this->actingAs($blocked)->post(route('admin.templates.store'), $payload)->assertRedirect(route('admin.login'));

        $temporary = User::factory()->mustChangePassword()->create();
        $this->actingAs($temporary)->get(route('admin.templates.index'))->assertRedirect(route('admin.password.edit'));
        $this->actingAs($temporary)->post(route('admin.templates.store'), $payload)->assertRedirect(route('admin.password.edit'));

        $this->assertSame(0, PageTemplate::query()->count());
    }

    public function test_invalid_document_json_is_rejected_with_a_clear_error(): void
    {
        $admin = User::factory()->create();

        $this->actingAs($admin)->post(
            route('admin.templates.store'),
            $this->templatePayload(['document' => '{это не json']),
        )->assertSessionHasErrors('document');

        $this->assertSame(0, PageTemplate::query()->count());
    }

    public function test_page_update_and_create_endpoints_call_the_page_policy(): void
    {
        $page = Page::factory()->create();
        $admin = User::factory()->create();

        Gate::before(fn (User $user, string $ability, array $arguments): ?bool => $ability === 'update'
            && ($arguments[0] ?? null) instanceof Page ? false : null);
        $this->actingAs($admin)->put(route('admin.pages.update', $page), ['title' => 'Запрещено'])->assertForbidden();
        $this->assertNotSame('Запрещено', $page->fresh()->title);

        Gate::before(fn (User $user, string $ability, array $arguments): ?bool => $ability === 'create'
            && ($arguments[0] ?? null) === Page::class ? false : null);
        $this->actingAs($admin)->post(route('admin.pages.store'), [
            'title' => 'Также запрещено',
            'editor_mode' => 'sections',
        ])->assertForbidden();
        $this->assertSame(1, Page::query()->count());
    }

    /** @param array<string, mixed> $overrides */
    private function templatePayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Шаблон администратора',
            'description' => 'Описание пользовательского шаблона',
            'category' => 'Базовые',
            'document' => json_encode(
                PageDocument::empty('sections', 'Шаблон администратора'),
                JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
            ),
            'is_active' => 1,
            'preview_path' => '/images/designs/gallery-1.svg',
            'sort_order' => 3,
        ], $overrides);
    }
}
