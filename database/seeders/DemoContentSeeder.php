<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\PageTemplate;
use App\Models\Tag;
use App\Models\User;
use App\Support\PageDocument;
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

        $templates = [
            [
                'slug' => 'blank',
                'name' => 'Пустая страница',
                'description' => 'Свободный холст без готового содержимого.',
                'category' => 'Базовые',
                'sort_order' => 1,
            ],
            [
                'slug' => 'info',
                'name' => 'Информационная страница',
                'description' => 'Заголовок, текст, изображение и кнопка.',
                'category' => 'Базовые',
                'sort_order' => 2,
            ],
            [
                'slug' => 'contacts',
                'name' => 'Контакты и адрес',
                'description' => 'Контактная информация, карта и ссылки.',
                'category' => 'Базовые',
                'sort_order' => 3,
            ],
        ];

        foreach ($templates as $template) {
            $document = PageDocument::empty('sections', $template['name']);
            $document['nodes'][0]['children'] = $this->templateNodes($template['slug']);
            PageTemplate::query()->updateOrCreate(['slug' => $template['slug']], [
                ...$template,
                'document' => $document,
                'is_system' => true,
                'is_active' => true,
            ]);
        }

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

    /** @return array<int, array<string, mixed>> */
    private function templateNodes(string $slug): array
    {
        $heading = [
            'id' => 'heading-1',
            'type' => 'heading',
            'name' => 'Заголовок',
            'visible' => true,
            'locked' => false,
            'styles' => ['fontSize' => 40, 'color' => '#0A4093', 'marginBottom' => 16],
            'props' => ['content' => 'Заголовок страницы', 'level' => 1],
            'responsive' => [],
            'children' => [],
        ];

        $text = [
            'id' => 'text-1',
            'type' => 'text',
            'name' => 'Текст',
            'visible' => true,
            'locked' => false,
            'styles' => ['fontSize' => 17, 'color' => '#334E68', 'lineHeight' => 1.6],
            'props' => ['html' => '<p>Опишите информацию для посетителя страницы.</p>'],
            'responsive' => [],
            'children' => [],
        ];

        return match ($slug) {
            'info' => [$heading, $text],
            'contacts' => [$heading, $text, [
                'id' => 'card-1',
                'type' => 'card',
                'name' => 'Контакты',
                'visible' => true,
                'locked' => false,
                'styles' => ['padding' => 24, 'borderRadius' => 18, 'backgroundColor' => '#FFFFFF'],
                'props' => ['title' => 'Контакты', 'content' => '344068, г. Ростов-на-Дону, проспект М. Нагибина, 33А/47'],
                'responsive' => [],
                'children' => [],
            ]],
            default => [],
        };
    }
}
