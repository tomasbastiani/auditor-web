<?php

namespace App\Models;

use App\Models\Concerns\BelongsToAgency;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Site extends Model
{
    use BelongsToAgency, HasFactory;

    protected $fillable = ['agency_id', 'prospect_id', 'domain', 'start_url', 'label'];

    public function prospect(): BelongsTo
    {
        return $this->belongsTo(Prospect::class);
    }

    public function audits(): HasMany
    {
        return $this->hasMany(Audit::class);
    }

    public function latestCompletedAudit(): HasOne
    {
        return $this->hasOne(Audit::class)->ofMany(['finished_at' => 'max', 'id' => 'max'], function ($q) {
            $q->where('status', Audit::STATUS_COMPLETED);
        });
    }

    /** Normaliza un host: minúsculas, sin "www.", sin barra final. */
    public static function normalizeDomain(string $host): string
    {
        $host = strtolower(trim($host));
        $host = preg_replace('/^www\./', '', $host);

        return rtrim($host, '/.');
    }
}
