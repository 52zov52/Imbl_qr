<?php

namespace Database\Factories;

use App\Models\PageTemplate;
use App\Support\PageDocument;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<PageTemplate> */
class PageTemplateFactory extends Factory
{
    protected $model = PageTemplate::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        $name = fake()->unique()->words(2, true);

        return [
            'slug' => Str::slug($name),
            'name' => $name,
            'description' => fake()->optional()->sentence(),
            'category' => fake()->optional()->randomElement(['Университет', 'Кафедра', 'Мероприятие', 'Сервис']),
            'document' => PageDocument::empty(),
            'is_system' => false,
            'is_active' => true,
            'sort_order' => fake()->numberBetween(0, 100),
        ];
    }
}
