<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\User;
use App\PageStatus;
use App\UserRole;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class PolicyMatrixTest extends TestCase
{
    use LazilyRefreshDatabase;

    /** @return array<string, array{0: string}> */
    public static function pageAbilities(): array
    {
        return [
            'viewAny' => ['viewAny'],
            'view' => ['view'],
            'create' => ['create'],
            'update' => ['update'],
            'publish' => ['publish'],
            'delete' => ['delete'],
            'restore' => ['restore'],
        ];
    }

    #[DataProvider('pageAbilities')]
    public function test_both_admin_roles_can_use_page_abilities(string $ability): void
    {
        $page = Page::factory()->create(['status' => PageStatus::Draft]);

        foreach ([UserRole::Admin, UserRole::SuperAdmin] as $role) {
            $user = User::factory()->create(['role' => $role]);
            $arguments = in_array($ability, ['viewAny', 'create'], true) ? Page::class : $page;
            $this->assertTrue(Gate::forUser($user)->allows($ability, $arguments));
        }
    }

    /** @return array<string, array{0: string}> */
    public static function superAdminAbilities(): array
    {
        return [
            'viewAny' => ['viewAny'],
            'create' => ['create'],
            'update' => ['update'],
            'delete' => ['delete'],
            'block' => ['block'],
            'changePassword' => ['changePassword'],
        ];
    }

    #[DataProvider('superAdminAbilities')]
    public function test_admin_role_is_denied_user_management_abilities(string $ability): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $target = User::factory()->create(['role' => UserRole::Admin]);

        $arguments = in_array($ability, ['viewAny', 'create'], true) ? User::class : $target;

        $this->assertFalse(Gate::forUser($admin)->allows($ability, $arguments));
    }

    #[DataProvider('superAdminAbilities')]
    public function test_super_admin_can_use_user_management_abilities_on_other_users(string $ability): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $target = User::factory()->create(['role' => UserRole::Admin]);

        $arguments = in_array($ability, ['viewAny', 'create'], true) ? User::class : $target;

        $this->assertTrue(Gate::forUser($superAdmin)->allows($ability, $arguments));
    }

    public function test_super_admin_cannot_modify_or_block_itself(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();

        foreach (['update', 'delete', 'block', 'changePassword'] as $ability) {
            $this->assertFalse(Gate::forUser($superAdmin)->allows($ability, $superAdmin));
        }
    }
}
