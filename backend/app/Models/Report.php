<?php

namespace App\Models;

use App\Models\Concerns\BelongsToAgency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Report extends Model
{
    use BelongsToAgency;

    protected $fillable = [
        'agency_id', 'audit_id', 'pdf_path', 'pdf_status', 'pdf_generated_at', 'share_token', 'share_enabled',
        'show_costs', 'share_expires_at', 'view_count',
    ];

    protected $hidden = ['pdf_path'];

    protected $casts = [
        'share_enabled' => 'boolean',
        'show_costs' => 'boolean',
        'pdf_generated_at' => 'datetime',
        'share_expires_at' => 'datetime',
        'view_count' => 'integer',
    ];

    public function audit(): BelongsTo
    {
        return $this->belongsTo(Audit::class);
    }

    public function isPubliclyAvailable(): bool
    {
        return $this->share_enabled
            && $this->share_token
            && (! $this->share_expires_at || $this->share_expires_at->isFuture());
    }
}
