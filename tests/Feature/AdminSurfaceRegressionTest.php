<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\PageTemplate;
use App\Models\User;
use App\Support\PageDocument;
use App\UserRole;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class AdminSurfaceRegressionTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_page_update_without_indexable_checkbox_saves_it_as_false(): void
    {
        $page = Page::factory()->create(['indexable' => true]);
        $superAdmin = User::factory()->superAdmin()->create();

        $response = $this->actingAs($superAdmin)->put(route('admin.pages.update', $page), [
            'title' => $page->title,
            'description' => $page->description,
        ]);

        $response->assertRedirect();
        $this->assertFalse($page->fresh()->indexable);
    }

    public function test_page_update_with_checked_indexable_checkbox_saves_it_as_true(): void
    {
        $page = Page::factory()->create(['indexable' => false]);
        $superAdmin = User::factory()->superAdmin()->create();

        $response = $this->actingAs($superAdmin)->put(route('admin.pages.update', $page), [
            'title' => $page->title,
            'description' => $page->description,
            'indexable' => '1',
        ]);

        $response->assertRedirect();
        $this->assertTrue($page->fresh()->indexable);
    }

    public function test_page_edit_form_submits_zero_when_indexable_checkbox_is_unchecked(): void
    {
        $page = Page::factory()->create();
        $superAdmin = User::factory()->superAdmin()->create();

        $response = $this->actingAs($superAdmin)->get(route('admin.pages.edit', $page));

        $response->assertOk()->assertSee('name="indexable" value="0"', false);
    }

    public function test_template_store_without_is_active_checkbox_creates_inactive_template(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();

        $response = $this->actingAs($superAdmin)->post(route('admin.templates.store'), [
            'name' => 'Шаблон без активности',
            'document' => json_encode(PageDocument::empty(), JSON_THROW_ON_ERROR),
        ]);

        $response->assertRedirect();
        $template = PageTemplate::query()->where('name', 'Шаблон без активности')->firstOrFail();
        $this->assertFalse($template->is_active);
    }

    public function test_template_update_without_is_active_checkbox_deactivates_template(): void
    {
        $template = PageTemplate::factory()->create(['is_active' => true]);
        $superAdmin = User::factory()->superAdmin()->create();

        $response = $this->actingAs($superAdmin)->put(route('admin.templates.update', $template), [
            'name' => $template->name,
            'document' => json_encode($template->document, JSON_THROW_ON_ERROR),
        ]);

        $response->assertRedirect();
        $this->assertFalse($template->fresh()->is_active);
    }

    public function test_template_forms_submit_zero_when_is_active_checkbox_is_unchecked(): void
    {
        $template = PageTemplate::factory()->create(['is_system' => false]);
        $superAdmin = User::factory()->superAdmin()->create();

        $createResponse = $this->actingAs($superAdmin)->get(route('admin.templates.create'));
        $editResponse = $this->actingAs($superAdmin)->get(route('admin.templates.edit', $template));

        $createResponse->assertOk()->assertSee('name="is_active" value="0"', false);
        $editResponse->assertOk()->assertSee('name="is_active" value="0"', false);
    }

    public function test_user_edit_page_hides_self_management_actions(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();

        $response = $this->actingAs($superAdmin)->get(route('admin.users.edit', $superAdmin));

        $response->assertOk()
            ->assertSee('Недоступно для собственного аккаунта')
            ->assertDontSee('Сбросить пароль')
            ->assertDontSee('Заблокировать')
            ->assertDontSee('Удалить аккаунт');
    }

    /** @return array<string, array{0: string, 1: string, 2: array<string, string>}> */
    public static function selfManagementRequests(): array
    {
        return [
            'update' => ['put', 'admin.users.update', [
                'name' => 'Renamed Self',
                'login' => 'renamed-self@iubip.local',
                'role' => 'admin',
            ]],
            'delete' => ['delete', 'admin.users.destroy', []],
            'block' => ['post', 'admin.users.block', []],
            'reset password' => ['post', 'admin.users.password', []],
        ];
    }

    #[DataProvider('selfManagementRequests')]
    public function test_super_admin_gets_403_for_self_management_request(
        string $httpMethod,
        string $routeName,
        array $payload,
    ): void {
        $superAdmin = User::factory()->superAdmin()->create();

        $response = $this->actingAs($superAdmin)->{$httpMethod}(route($routeName, $superAdmin), $payload);

        $response->assertForbidden();
    }

    public function test_profile_update_without_role_input_succeeds_and_keeps_role(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $target = User::factory()->create(['role' => UserRole::Admin]);

        $response = $this->actingAs($superAdmin)->put(route('admin.users.update', $target), [
            'name' => 'Обновлённое имя',
            'login' => $target->email,
        ]);

        $response->assertRedirect();
        $this->assertSame(UserRole::Admin, $target->fresh()->role);
    }

    public function test_posting_super_admin_role_cannot_escalate_another_account(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $target = User::factory()->create(['role' => UserRole::Admin]);

        $response = $this->actingAs($superAdmin)->put(route('admin.users.update', $target), [
            'name' => $target->name,
            'login' => $target->email,
            'role' => UserRole::SuperAdmin->value,
        ]);

        $response->assertRedirect()->assertSessionHasErrors('role');
        $this->assertSame(UserRole::Admin, $target->fresh()->role);
    }
}
