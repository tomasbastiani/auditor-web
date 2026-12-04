<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RoadmapItem extends Model
{
    /** week_number = 0 significa "Más adelante". */
    public const LATER = 0;

    protected $fillable = ['audit_id', 'week_number', 'finding_id', 'sort_order'];

    protected $casts = [
        'audit_id' => 'integer',
        'week_number' => 'integer',
        'finding_id' => 'integer',
        'sort_order' => 'integer',
    ];

    public function finding(): BelongsTo
    {
        return $this->belongsTo(Finding::class);
    }
}
