<?php

namespace Tests\Feature;

use App\Models\User;
use App\UserRole;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AuthAndAccessTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_guest_is_redirected_to_login_from_admin_dashboard(): void
    {
        $response = $this->get(route('admin.dashboard'));

        $response->assertRedirect(route('admin.login'));
    }

    public function test_authenticated_user_is_redirected_from_login_to_dashboard(): void
    {
        $user = User::factory()->create([
            'must_change_password' => false,
        ]);

        $response = $this->actingAs($user)->get(route('admin.login'));

        $response->assertRedirect(route('admin.dashboard'));
    }

    public function test_login_rejects_unknown_account_without_authenticating(): void
    {
        $response = $this->post(route('admin.login.submit'), [
            'login' => 'missing@iubip.local',
            'password' => 'WrongPassword!2026',
        ]);

        $response->assertSessionHasErrors('login');
        $this->assertGuest();
    }

    public function test_valid_credentials_authenticate_the_user(): void
    {
        $user = User::factory()->create([
            'email' => 'editor@iubip.local',
            'password' => 'ValidPassword!2026',
            'must_change_password' => false,
        ]);

        $response = $this->post(route('admin.login.submit'), [
            'login' => 'editor@iubip.local',
            'password' => 'ValidPassword!2026',
        ]);

        $response->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_forced_password_change_redirects_to_password_form(): void
    {
        $user = User::factory()->mustChangePassword()->create();

        $response = $this->actingAs($user)->get(route('admin.dashboard'));

        $response->assertRedirect(route('admin.password.edit'));
    }

    public function test_forced_password_change_returns_409_json_for_api_request(): void
    {
        $user = User::factory()->mustChangePassword()->create();

        $response = $this->actingAs($user)->getJson(route('api.v1.admin.media.index'));

        $response->assertStatus(409)
            ->assertExactJson([
                'error' => [
                    'code' => 'PASSWORD_CHANGE_REQUIRED',
                    'message' => 'Необходимо сменить пароль.',
                ],
            ]);
    }

    #[DataProvider('adminRoles')]
    public function test_dashboard_is_available_to_admin_roles(UserRole $role): void
    {
        $user = User::factory()->create(['role' => $role]);

        $response = $this->actingAs($user)->get(route('admin.dashboard'));

        $response->assertOk();
    }

    /** @return array<string, array{0: UserRole}> */
    public static function adminRoles(): array
    {
        return [
            'admin' => [UserRole::Admin],
            'super_admin' => [UserRole::SuperAdmin],
        ];
    }

    public function test_user_can_replace_a_forced_temporary_password(): void
    {
        $user = User::factory()->mustChangePassword()->create([
            'password' => 'TemporaryPassword!2026',
        ]);

        $response = $this->actingAs($user)->put(route('admin.password.update'), [
            'current_password' => 'TemporaryPassword!2026',
            'password' => 'NewPassword!2026',
            'password_confirmation' => 'NewPassword!2026',
        ]);

        $response->assertRedirect(route('admin.dashboard'));
        $this->assertFalse((bool) $user->fresh()->must_change_password);
        $this->assertTrue(Hash::check('NewPassword!2026', $user->fresh()->password));
    }

    /** @return array<string, array{0: string}> */
    public static function superAdminRoutes(): array
    {
        return [
            'users' => ['admin.users.index'],
            'settings' => ['admin.settings.index'],
            'audit' => ['admin.audit.index'],
            'backups' => ['admin.backups.index'],
        ];
    }

    #[DataProvider('superAdminRoutes')]
    public function test_admin_role_cannot_open_super_admin_sections(string $routeName): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        $response = $this->actingAs($admin)->get(route($routeName));

        $response->assertForbidden();
    }

    #[DataProvider('superAdminRoutes')]
    public function test_super_admin_can_open_super_admin_sections(string $routeName): void
    {
        $superAdmin = User::factory()->superAdmin()->create();

        $response = $this->actingAs($superAdmin)->get(route($routeName));

        $response->assertOk();
    }

    public function test_blocked_user_is_logged_out_and_cannot_use_admin_sections(): void
    {
        $blocked = User::factory()->blocked()->create();

        $response = $this->actingAs($blocked)->get(route('admin.dashboard'));

        $response->assertRedirect(route('admin.login'));
        $this->assertGuest();
    }
}
