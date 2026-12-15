<?php

namespace App\Http\Requests\Report;

use App\Models\Report;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (! $this->has('category') && $this->has('type')) {
            $this->merge(['category' => $this->input('type')]);
        }
        if (! $this->has('address') && $this->has('location')) {
            $this->merge(['address' => $this->input('location')]);
        }
        if (! $this->has('latitude') && $this->has('lat')) {
            $this->merge(['latitude' => $this->input('lat')]);
        }
        if (! $this->has('longitude') && $this->has('lng')) {
            $this->merge(['longitude' => $this->input('lng')]);
        }
    }

    public function rules(): array
    {
        return [
            'category' => ['required', 'string', Rule::in(Report::CATEGORIES)],
            'title' => ['required', 'string', 'min:3', 'max:180'],
            'description' => ['required', 'string', 'min:5', 'max:5000'],
            'address' => ['required', 'string', 'min:3', 'max:255'],
            'area' => ['required', 'string', Rule::in(Report::AREAS)],
            'latitude' => ['required', 'numeric', 'between:-7.5,-6.5'],
            'longitude' => ['required', 'numeric', 'between:107.2,108.1'],
            'photo' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ];
    }

    public function messages(): array
    {
        return [
            'category.in' => 'Kategori kejadian tidak valid.',
            'area.in' => 'Wilayah Bandung tidak valid.',
            'latitude.between' => 'Koordinat latitude berada di luar cakupan wilayah Kota Bandung dan sekitarnya.',
            'longitude.between' => 'Koordinat longitude berada di luar cakupan wilayah Kota Bandung dan sekitarnya.',
            'photo.image' => 'File bukti harus berupa gambar yang valid.',
            'photo.mimes' => 'Format foto harus JPG, JPEG, PNG, atau WEBP.',
            'photo.max' => 'Ukuran foto maksimal 5 MB.',
        ];
    }
}
