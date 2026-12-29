<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class GoogleLoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (! $this->has('credential') && $this->has('id_token')) {
            $this->merge(['credential' => $this->input('id_token')]);
        }

        if ($this->has('credential')) {
            $this->merge(['credential' => trim((string) $this->input('credential'))]);
        }
    }

    public function rules(): array
    {
        return [
            'credential' => ['required', 'string', 'min:20', 'max:4096'],
        ];
    }

    public function messages(): array
    {
        return [
            'credential.required' => 'Token kredensial Google wajib dikirim.',
            'credential.min' => 'Format token Google tidak valid.',
        ];
    }
}
