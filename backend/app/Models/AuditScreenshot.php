<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuditScreenshot extends Model
{
    protected $fillable = ['audit_id', 'device', 'path', 'width', 'height'];

    protected $hidden = ['path'];

    public function audit(): BelongsTo
    {
        return $this->belongsTo(Audit::class);
    }
}
