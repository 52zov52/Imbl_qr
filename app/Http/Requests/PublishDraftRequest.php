<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class PublishDraftRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'session_token' => ['required', 'string', 'max:64'],
        ];
    }
}
