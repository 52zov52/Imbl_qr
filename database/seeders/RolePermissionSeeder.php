<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        $roles = [
            'super_admin' => ['Super Admin', 'Полный доступ ко всем разделам и аккаунтам'],
            'admin' => ['Admin', 'Управление страницами, медиа и аналитикой'],
        ];

        foreach ($roles as $id => [$name, $description]) {
            Role::query()->updateOrCreate(['id' => $id], [
                'name' => $name,
                'description' => $description,
            ]);
        }

        $permissions = [
            'pages.view' => ['Просмотр страниц', 'pages'],
            'pages.edit' => ['Редактирование страниц', 'pages'],
            'pages.publish' => ['Публикация страниц', 'pages'],
            'media.upload' => ['Загрузка медиа', 'media'],
            'analytics.view' => ['Просмотр аналитики', 'analytics'],
            'users.manage' => ['Управление аккаунтами', 'users'],
            'system.manage' => ['Настройки системы', 'system'],
            'backups.manage' => ['Резервные копии', 'system'],
        ];

        foreach ($permissions as $id => [$name, $group]) {
            Permission::query()->updateOrCreate(['id' => $id], [
                'name' => $name,
                'group' => $group,
            ]);
        }

        Role::query()->find('super_admin')?->permissions()->sync(array_keys($permissions));
        Role::query()->find('admin')?->permissions()->sync([
            'pages.view', 'pages.edit', 'pages.publish', 'media.upload', 'analytics.view',
        ]);
    }
}
