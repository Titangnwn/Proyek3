<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class UpdatePasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $hasPassword = $this->user()?->hasPassword() ?? true;

        return [
            'current_password' => $hasPassword
                ? ['required', 'string', 'current_password']
                : ['nullable', 'string'],
            'password' => ['required', 'string', 'min:6', 'max:100', 'confirmed'],
        ];
    }

    public function messages(): array
    {
        return [
            'current_password.current_password' => 'Password saat ini tidak sesuai.',
            'password.confirmed' => 'Konfirmasi password baru tidak sesuai.',
            'password.min' => 'Password baru minimal 6 karakter.',
        ];
    }
}
