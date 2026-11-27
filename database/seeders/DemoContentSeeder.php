<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\PageTemplate;
use App\Models\Tag;
use App\Models\User;
use App\Support\PageTemplateDesigns;
use App\UserRole;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class DemoContentSeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            ['slug' => 'university', 'name' => 'Университет', 'color' => '#0A4093', 'sort_order' => 1],
            ['slug' => 'admissions', 'name' => 'Абитуриентам', 'color' => '#F24944', 'sort_order' => 2],
            ['slug' => 'students', 'name' => 'Студентам', 'color' => '#3D5074', 'sort_order' => 3],
            ['slug' => 'services', 'name' => 'Сервисы', 'color' => '#1E3D77', 'sort_order' => 4],
        ];

        foreach ($categories as $category) {
            Category::query()->updateOrCreate(['slug' => $category['slug']], $category);
        }

        foreach (['qr', 'информация', 'кампус', 'ростов'] as $name) {
            Tag::query()->firstOrCreate(['slug' => Str::slug($name)], ['name' => $name]);
        }

        foreach (PageTemplateDesigns::all() as $definition) {
            $attributes = [
                'name' => $definition['name'],
                'description' => $definition['description'],
                'category' => $definition['category'],
                'document' => $definition['document'],
                'preview_path' => $definition['preview_path'],
                'is_system' => true,
                'is_active' => true,
                'sort_order' => $definition['sort_order'],
            ];

            $template = PageTemplate::query()->where('slug', $definition['slug'])->first();
            if ($template === null) {
                PageTemplate::query()->create(['slug' => $definition['slug'], ...$attributes]);

                continue;
            }

            // A user template may legitimately occupy the same slug. Never
            // overwrite it with a system design.
            if ((bool) $template->is_system) {
                $template->update($attributes);
            }
        }

        // Known demo passwords must never create admin accounts in production.
        if (app()->environment(['local', 'testing'])) {
            $superAdmin = User::query()->firstOrCreate(['email' => 'superadmin@iubip.local'], [
                'name' => 'Главный администратор',
                'display_name' => 'Главный администратор',
                'password' => Hash::make('SuperAdmin!2026'),
                'role' => UserRole::SuperAdmin,
                'must_change_password' => true,
            ]);
            $superAdmin->role = UserRole::SuperAdmin;
            $superAdmin->blocked_at = null;
            $superAdmin->save();

            $admin = User::query()->firstOrCreate(['email' => 'admin@iubip.local'], [
                'name' => 'Администратор',
                'display_name' => 'Администратор',
                'password' => Hash::make('AdminDemo!2026'),
                'role' => UserRole::Admin,
                'must_change_password' => true,
            ]);
            $admin->role = UserRole::Admin;
            $admin->blocked_at = null;
            $admin->save();
        }
    }
}
