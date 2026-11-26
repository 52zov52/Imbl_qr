<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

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
            'is_demo' => ['sometimes', 'boolean'],
            'template_id' => [
                'nullable',
                'integer',
                Rule::exists('page_templates', 'id')->where(static fn ($query): mixed => $query->where('is_active', true)),
            ],
            // The document always comes from the chosen design or from a fresh
            // empty document. A client-supplied document would be ignored, so
            // reject it instead of accepting a silently discarded value.
            'document' => ['prohibited'],
        ];
    }
}
