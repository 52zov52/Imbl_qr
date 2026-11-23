<?php

namespace Database\Factories;

use App\Models\Page;
use App\Models\PageVersion;
use App\Models\User;
use App\PageStatus;
use App\Support\PageDocument;
use App\VersionKind;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Page> */
class PageFactory extends Factory
{
    protected $model = Page::class;

    public function configure(): static
    {
        return $this->afterCreating(function (Page $page): void {
            $version = PageVersion::query()->create([
                'page_id' => $page->id,
                'number' => 1,
                'kind' => VersionKind::Manual,
                'label' => 'Создание страницы',
                'document' => $page->draft_document,
                'created_by' => $page->created_by,
            ]);

            $page->forceFill(['current_version_id' => $version->id])->save();
        });
    }

    /** @return array<string, mixed> */
    public function definition(): array
    {
        $title = fake()->sentence(3);

        return [
            'public_id' => Str::lower(Str::random(10)),
            'qr_token' => Str::lower(Str::random(12)),
            'title' => $title,
            'description' => fake()->optional()->sentence(12),
            'status' => PageStatus::Draft,
            'editor_mode' => 'sections',
            'draft_document' => PageDocument::empty('sections', $title),
            'created_by' => User::factory(),
            'updated_by' => null,
            'last_editor_id' => null,
            'is_demo' => false,
            'indexable' => true,
        ];
    }

    public function published(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => PageStatus::Published,
            'published_document' => $attributes['draft_document'],
            'published_at' => now()->subDays(random_int(1, 30)),
        ]);
    }

    public function demo(): static
    {
        return $this->state(fn (array $attributes): array => ['is_demo' => true]);
    }
}
