<?php

namespace Database\Factories;

use App\Models\Page;
use App\Models\PageVersion;
use App\Support\PageDocument;
use App\VersionKind;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<PageVersion> */
class PageVersionFactory extends Factory
{
    protected $model = PageVersion::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'page_id' => Page::factory(),
            'number' => fake()->numberBetween(1, 20),
            'kind' => VersionKind::Auto,
            'label' => fake()->optional()->sentence(3),
            'document' => PageDocument::empty(),
            'created_by' => null,
        ];
    }
}
