<?php

namespace App\Http\Requests;

use App\Support\CurrentAgency;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SiteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'url' => [$this->isMethod('post') ? 'required' : 'sometimes', 'string', 'max:2048'],
            'label' => ['nullable', 'string', 'max:150'],
            'prospect_id' => ['nullable', 'integer', Rule::exists('prospects', 'id')->where('agency_id', CurrentAgency::id())],
        ];
    }
}
