<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class UpdateQrRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'foreground' => ['required', 'string', 'max:16'],
            'background' => ['required', 'string', 'max:16'],
            'size' => ['required', 'integer', 'min:256', 'max:2048'],
            'margin' => ['required', 'integer', 'min:4', 'max:64'],
            'caption' => ['nullable', 'string', 'max:120'],
            'error_correction' => ['required', 'integer', 'min:0', 'max:3'],
            'logo_asset_id' => ['nullable', 'string', 'max:64'],
        ];
    }
}
