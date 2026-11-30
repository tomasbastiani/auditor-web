<?php

namespace App\Models;

use App\Models\Concerns\BelongsToAgency;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Audit extends Model
{
    use BelongsToAgency, HasFactory;

    public const STATUS_QUEUED = 'queued';

    public const STATUS_RUNNING = 'running';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_FAILED = 'failed';

    // Pasos de progreso mostrados en la UI (sección 8.2)
    public const STEP_OPENING = 'Abriendo el sitio';

    public const STEP_SPEED = 'Midiendo velocidad';

    public const STEP_CHECKS = 'Revisando SEO y seguridad';

    public const STEP_AI = 'Analizando diseño con IA';

    public const STEP_REPORT = 'Armando el informe';

    public const STEPS = [self::STEP_OPENING, self::STEP_SPEED, self::STEP_CHECKS, self::STEP_AI, self::STEP_REPORT];

    protected $fillable = [
        'agency_id', 'site_id', 'requested_by', 'url', 'status', 'progress_step', 'error_message',
        'started_at', 'finished_at', 'duration_ms', 'scores', 'tech_stack', 'metrics', 'executive_summary',
        'ai_driver', 'ai_tokens_in', 'ai_tokens_out', 'ai_cost', 'ai_meta', 'raw_path',
    ];

    protected $casts = [
        'scores' => 'array',
        'tech_stack' => 'array',
        'metrics' => 'array',
        'ai_meta' => 'array',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
        'ai_cost' => 'float',
    ];

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function findings(): HasMany
    {
        return $this->hasMany(Finding::class);
    }

    public function screenshots(): HasMany
    {
        return $this->hasMany(AuditScreenshot::class);
    }

    public function roadmapItems(): HasMany
    {
        return $this->hasMany(RoadmapItem::class)->orderBy('week_number')->orderBy('sort_order');
    }

    public function report(): HasOne
    {
        return $this->hasOne(Report::class);
    }

    public function isFinished(): bool
    {
        return in_array($this->status, [self::STATUS_COMPLETED, self::STATUS_FAILED], true);
    }

    /** Auditoría completada anterior del mismo sitio. */
    public function previousCompleted(): ?self
    {
        return static::query()
            ->where('site_id', $this->site_id)
            ->where('status', self::STATUS_COMPLETED)
            ->where('id', '!=', $this->id)
            ->where(function ($q) {
                $q->where('finished_at', '<', $this->finished_at ?? now())
                    ->orWhere(function ($q2) {
                        $q2->where('finished_at', $this->finished_at)->where('id', '<', $this->id);
                    });
            })
            ->orderByDesc('finished_at')->orderByDesc('id')
            ->first();
    }

    public function storageDir(): string
    {
        return 'audits/'.$this->id;
    }
}
