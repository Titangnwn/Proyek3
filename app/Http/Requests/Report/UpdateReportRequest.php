<?php

namespace App\Http\Requests\Report;

use App\Models\Report;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'category' => ['sometimes', 'required', 'string', Rule::in(Report::CATEGORIES)],
            'title' => ['sometimes', 'required', 'string', 'min:3', 'max:180'],
            'description' => ['sometimes', 'required', 'string', 'min:5', 'max:5000'],
            'address' => ['sometimes', 'required', 'string', 'min:3', 'max:255'],
            'area' => ['sometimes', 'required', 'string', Rule::in(Report::AREAS)],
            'latitude' => ['sometimes', 'required', 'numeric', 'between:-7.5,-6.5'],
            'longitude' => ['sometimes', 'required', 'numeric', 'between:107.2,108.1'],
            'photo' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ];
    }
}
