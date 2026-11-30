<?php

namespace App\Models;

use App\Models\Concerns\BelongsToAgency;
use Illuminate\Database\Eloquent\Model;

class UsageEvent extends Model
{
    use BelongsToAgency;

    public const AUDIT_REQUESTED = 'AUDIT_REQUESTED';

    public const AUDIT_COMPLETED = 'AUDIT_COMPLETED';

    public const AUDIT_FAILED = 'AUDIT_FAILED';

    public const REPORT_PDF_GENERATED = 'REPORT_PDF_GENERATED';

    public const REPORT_SHARED = 'REPORT_SHARED';

    public const REPORT_VIEWED = 'REPORT_VIEWED';

    protected $fillable = ['agency_id', 'user_id', 'type', 'payload'];

    protected $casts = ['payload' => 'array'];
}
