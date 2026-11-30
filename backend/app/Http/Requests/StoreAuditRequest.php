<?php

namespace App\Http\Requests;

use App\Support\CurrentAgency;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAuditRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'url' => [$this->route('site') ? 'nullable' : 'required', 'string', 'max:2048'],
            'prospect_id' => ['nullable', 'integer', Rule::exists('prospects', 'id')->where('agency_id', CurrentAgency::id())],
        ];
    }
}
