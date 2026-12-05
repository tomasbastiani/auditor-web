<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ShareReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'expires_at' => ['nullable', 'date', 'after:now'],
            'show_costs' => ['sometimes', 'boolean'],
            'regenerate' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return ['expires_at.after' => 'La fecha de vencimiento tiene que ser futura.'];
    }
}
