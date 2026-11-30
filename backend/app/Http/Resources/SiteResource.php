<?php

namespace App\Http\Resources;

use App\Models\Audit;
use Illuminate\Http\Resources\Json\JsonResource;

class SiteResource extends JsonResource
{
    public function toArray($request): array
    {
        $completed = $this->relationLoaded('audits')
            ? $this->audits->where('status', Audit::STATUS_COMPLETED)->sortByDesc(fn ($a) => [$a->finished_at?->timestamp, $a->id])->values()
            : collect();
        $last = $completed->get(0);
        $prev = $completed->get(1);
        $lastScore = $last?->scores['overall'] ?? null;
        $prevScore = $prev?->scores['overall'] ?? null;
        $trend = null;
        if ($lastScore !== null && $prevScore !== null) {
            $trend = $lastScore > $prevScore ? 'up' : ($lastScore < $prevScore ? 'down' : 'same');
        }

        return [
            'id' => $this->id,
            'domain' => $this->domain,
            'start_url' => $this->start_url,
            'label' => $this->label,
            'prospect_id' => $this->prospect_id,
            'prospect' => $this->whenLoaded('prospect', fn () => $this->prospect ? [
                'id' => $this->prospect->id,
                'name' => $this->prospect->name,
                'company' => $this->prospect->company,
            ] : null),
            'last_score' => $this->when($this->relationLoaded('audits'), $lastScore),
            'last_audit_at' => $this->when($this->relationLoaded('audits'), $last?->finished_at?->toIso8601String()),
            'last_audit_id' => $this->when($this->relationLoaded('audits'), $last?->id),
            'trend' => $this->when($this->relationLoaded('audits'), $trend),
            'audits_count' => $this->whenCounted('audits'),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
