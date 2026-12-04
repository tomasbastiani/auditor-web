<?php

namespace App\Services\Report;

use App\Models\Finding;
use Illuminate\Support\Collection;

/**
 * priority_score = (impacto × peso de la severidad) / esfuerzo.
 * El ranking 1..N incluye solo hallazgos abiertos o aceptados; los descartados quedan sin ranking.
 * Empates: mayor impacto primero, después menos horas y, por último, el orden de creación.
 */
class Prioritizer
{
    /**
     * @param  Collection<int, Finding>  $findings
     * @return Collection<int, Finding> los hallazgos rankeados, en orden
     */
    public function apply(Collection $findings): Collection
    {
        $weights = config('auditor.severity_weights');

        foreach ($findings as $f) {
            $weight = (float) ($weights[$f->severity] ?? 1);
            $f->priority_score = round(($f->impact * $weight) / max(1, $f->effort), 3);
        }

        $ranked = $findings
            ->filter(fn (Finding $f) => $f->status !== 'dismissed')
            ->sort(fn (Finding $a, Finding $b) => [$b->priority_score, $b->impact, $a->hours_max, $a->id] <=> [$a->priority_score, $a->impact, $b->hours_max, $b->id])
            ->values();

        foreach ($findings as $f) {
            $f->priority_rank = null;
        }
        foreach ($ranked as $i => $f) {
            $f->priority_rank = $i + 1;
        }

        return $ranked;
    }
}
