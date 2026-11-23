<?php

namespace Database\Factories;

use App\MediaKind;
use App\MediaStatus;
use App\Models\MediaAsset;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<MediaAsset> */
class MediaAssetFactory extends Factory
{
    protected $model = MediaAsset::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'uuid' => (string) Str::uuid(),
            'original_name' => fake()->word().'.png',
            'path' => 'media/image/'.fake()->uuid().'.png',
            'disk' => 'public',
            'mime_type' => 'image/png',
            'kind' => MediaKind::Image,
            'size_bytes' => fake()->numberBetween(1000, 500000),
            'status' => MediaStatus::Ready,
            'uploaded_by' => User::factory(),
        ];
    }
}
