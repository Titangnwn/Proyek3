<?php

namespace App\Http\Requests\Report;

use App\Models\Report;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateReportStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'status' => ['required', 'string', Rule::in(Report::STATUSES)],
        ];
    }

    public function messages(): array
    {
        return [
            'status.in' => 'Status laporan tidak valid. Gunakan PENDING, CONFIRMED, REJECTED, atau RESOLVED.',
        ];
    }
}
