<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class StoreTemplateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:500'],
            'category' => ['nullable', 'string', 'max:60'],
            'document' => ['required', 'array'],
            'document.nodes' => ['required', 'array', 'max:500'],
            'is_active' => ['sometimes', 'boolean'],
            'preview_path' => [
                'nullable',
                'string',
                'max:255',
                'not_regex:/^\/\//',
                'regex:/^(?:\/|https:\/\/)/',
            ],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'document.required' => 'Укажите структуру документа в формате JSON.',
            'document.array' => 'Структура документа должна быть корректным JSON-объектом.',
            'document.nodes.required' => 'Документ должен содержать массив nodes.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $document = $this->input('document');
        if (! is_string($document)) {
            return;
        }

        $decoded = json_decode($document, true);
        if (json_last_error() !== JSON_ERROR_NONE || ! is_array($decoded)) {
            $this->merge(['document' => null]);

            return;
        }

        $this->merge(['document' => $decoded]);
    }
}
