<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class SaveDraftRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'document' => ['required', 'array'],
            'document.nodes' => ['required', 'array', 'max:500'],
            'kind' => ['sometimes', 'string', 'in:auto,manual'],
            'label' => ['sometimes', 'nullable', 'string', 'max:120'],
            'session_token' => ['sometimes', 'string', 'max:64'],
        ];
    }
}
