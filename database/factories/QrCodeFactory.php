<?php

namespace Database\Factories;

use App\Models\Page;
use App\Models\QrCode;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<QrCode> */
class QrCodeFactory extends Factory
{
    protected $model = QrCode::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'page_id' => Page::factory(),
            'token' => fake()->unique()->bothify('qr????????????'),
            'target_url' => fake()->url(),
            'foreground' => '#102A43',
            'background' => '#FFFFFF',
            'size' => 720,
            'margin' => 20,
            'corner_style' => 'rounded',
            'error_correction' => 3,
        ];
    }
}
