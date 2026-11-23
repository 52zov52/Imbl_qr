<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class StorePageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:500'],
            'editor_mode' => ['required', 'string', 'in:sections,canvas'],
            'template_id' => ['nullable', 'integer', 'exists:page_templates,id'],
            'document' => ['sometimes', 'array'],
        ];
    }
}
