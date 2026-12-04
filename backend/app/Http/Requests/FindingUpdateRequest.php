<?php

namespace App\Http\Requests;

use App\Models\Finding;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FindingUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'business_explanation' => ['sometimes', 'required', 'string', 'max:5000'],
            'fix_suggestion' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'hours_min' => ['sometimes', 'required', 'numeric', 'min:0', 'max:999'],
            'hours_max' => ['sometimes', 'required', 'numeric', 'min:0', 'max:999'],
            'status' => ['sometimes', 'required', Rule::in(Finding::STATUSES)],
        ];
    }

    public function attributes(): array
    {
        return [
            'title' => 'título',
            'business_explanation' => 'explicación',
            'fix_suggestion' => 'cómo resolverlo',
            'hours_min' => 'horas mínimas',
            'hours_max' => 'horas máximas',
            'status' => 'estado',
        ];
    }
}
