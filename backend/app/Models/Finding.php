<?php

namespace App\Models;

use App\Models\Concerns\BelongsToAgency;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Finding extends Model
{
    use BelongsToAgency, HasFactory;

    public const SEVERITIES = ['critical', 'high', 'medium', 'low'];

    public const STATUSES = ['open', 'accepted', 'dismissed'];

    protected $fillable = [
        'agency_id', 'audit_id', 'finding_type_id', 'dimension', 'code', 'title', 'business_explanation',
        'technical_detail', 'fix_suggestion', 'severity', 'impact', 'effort', 'hours_min', 'hours_max',
        'cost_min', 'cost_max', 'priority_score', 'priority_rank', 'source', 'is_suggestion', 'evidence',
        'status', 'edited_by',
    ];

    protected $casts = [
        'impact' => 'integer',
        'effort' => 'integer',
        'hours_min' => 'float',
        'hours_max' => 'float',
        'cost_min' => 'float',
        'cost_max' => 'float',
        'priority_score' => 'float',
        'priority_rank' => 'integer',
        'is_suggestion' => 'boolean',
        'evidence' => 'array',
        'audit_id' => 'integer',
        'edited_by' => 'integer',
    ];

    public function audit(): BelongsTo
    {
        return $this->belongsTo(Audit::class);
    }

    public function findingType(): BelongsTo
    {
        return $this->belongsTo(FindingType::class);
    }
}
