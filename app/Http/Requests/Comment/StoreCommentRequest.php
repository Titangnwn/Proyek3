<?php

namespace App\Http\Requests\Comment;

use Illuminate\Foundation\Http\FormRequest;

class StoreCommentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (! $this->has('comment') && $this->has('text')) {
            $this->merge(['comment' => $this->input('text')]);
        }

        if ($this->has('comment')) {
            $this->merge(['comment' => trim((string) $this->input('comment'))]);
        }
    }

    public function rules(): array
    {
        return [
            'comment' => ['required', 'string', 'min:1', 'max:500'],
            'photo' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ];
    }

    public function messages(): array
    {
        return [
            'comment.required' => 'Komentar tidak boleh kosong.',
            'comment.max' => 'Komentar maksimal 500 karakter.',
            'photo.image' => 'Lampiran harus berupa gambar yang valid.',
            'photo.mimes' => 'Format foto harus JPG, JPEG, PNG, atau WEBP.',
            'photo.max' => 'Ukuran foto maksimal 5 MB.',
        ];
    }
}
