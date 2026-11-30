<?php

namespace App\Models;

use App\Models\Concerns\BelongsToAgency;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class FindingType extends Model
{
    use BelongsToAgency, HasFactory;

    protected $fillable = [
        'agency_id', 'code', 'dimension', 'default_title', 'default_business_explanation', 'default_fix',
        'impact', 'effort', 'hours_min', 'hours_max', 'is_active',
    ];

    protected $casts = [
        'impact' => 'integer',
        'effort' => 'integer',
        'hours_min' => 'float',
        'hours_max' => 'float',
        'is_active' => 'boolean',
    ];
}
