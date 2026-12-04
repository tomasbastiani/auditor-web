<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\URL;

class AuditResource extends JsonResource
{
    /** Datos del informe completo (solo en el detalle de una auditoría completa). */
    public ?array $reportData = null;

    public function withReport(?array $report): static
    {
        $this->reportData = $report;

        return $this;
    }

    public function toArray($request): array
    {
        return [
            'report' => $this->when($this->reportData !== null, fn () => $this->reportData),
            'id' => $this->id,
            'site_id' => $this->site_id,
            'domain' => $this->whenLoaded('site', fn () => $this->site->domain),
            'url' => $this->url,
            'status' => $this->status,
            'progress_step' => $this->progress_step,
            'error_message' => $this->error_message,
            'scores' => $this->scores,
            'created_at' => $this->created_at?->toIso8601String(),
            'started_at' => $this->started_at?->toIso8601String(),
            'finished_at' => $this->finished_at?->toIso8601String(),
            'duration_ms' => $this->duration_ms,
            'screenshots' => $this->whenLoaded('screenshots', fn () => $this->screenshots->map(fn ($s) => [
                'device' => $s->device,
                'width' => $s->width,
                'height' => $s->height,
                'url' => self::screenshotUrl($this->id, $s->device),
            ])->values()),
        ];
    }

    /** URL firmada y temporal: las capturas no se sirven por ruta directa. */
    public static function screenshotUrl(int $auditId, string $device): string
    {
        $signed = URL::temporarySignedRoute('audits.screenshot', now()->addHours(2), ['audit' => $auditId, 'device' => $device], false);

        return $signed;
    }
}
