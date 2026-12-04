<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

class FindingResource extends JsonResource
{
    /** Si es false, no se exponen costos (link público con "mostrar costos" desactivado). */
    public bool $showCosts = true;

    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'dimension' => $this->dimension,
            'code' => $this->code,
            'title' => $this->title,
            'business_explanation' => $this->business_explanation,
            'technical_detail' => $this->technical_detail,
            'fix_suggestion' => $this->fix_suggestion,
            'severity' => $this->severity,
            'impact' => $this->impact,
            'effort' => $this->effort,
            'hours_min' => $this->hours_min,
            'hours_max' => $this->hours_max,
            'cost_min' => $this->showCosts ? $this->cost_min : null,
            'cost_max' => $this->showCosts ? $this->cost_max : null,
            'priority_score' => $this->priority_score,
            'priority_rank' => $this->priority_rank,
            'source' => $this->source,
            'is_suggestion' => $this->is_suggestion,
            'evidence' => $this->evidence,
            'status' => $this->status,
            'edited' => $this->edited_by !== null,
            // Texto redactado por la IA (y no editado después por el equipo)
            'ai_written' => ! empty($this->evidence['ai_rewritten']) && $this->edited_by === null,
        ];
    }
}
