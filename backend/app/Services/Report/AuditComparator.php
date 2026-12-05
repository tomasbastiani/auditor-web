<?php

namespace App\Services\Report;

use App\Models\Audit;
use App\Models\Finding;
use Illuminate\Support\Collection;

/**
 * Compara dos auditorías del mismo sitio (SPEC 6.7): diferencia de puntajes y hallazgos
 * resueltos (estaban y ya no), nuevos y persistentes, comparando por `code`.
 * Las sugerencias de IA no entran en la comparación: su código es genérico y su texto cambia en cada análisis.
 */
class AuditComparator
{
    /** Dimensiones que se comparan (más el puntaje general). */
    public const SCORE_KEYS = ['overall', 'performance', 'seo', 'accessibility', 'security', 'ux', 'content'];

    /**
     * @param  Audit  $base  la auditoría que se está mirando (normalmente la más nueva)
     * @param  Audit  $other  la auditoría contra la que se compara
     */
    public function compare(Audit $base, Audit $other): array
    {
        $baseFindings = $this->comparable($base);
        $otherFindings = $this->comparable($other);

        $diff = [];
        foreach (self::SCORE_KEYS as $key) {
            $a = $base->scores[$key] ?? null;
            $b = $other->scores[$key] ?? null;
            if ($a !== null || $b !== null) {
                $diff[$key] = $a !== null && $b !== null ? (int) $a - (int) $b : null;
            }
        }

        $list = fn (Collection $c) => $c->map(fn (Finding $f) => [
            'code' => $f->code,
            'title' => $f->title,
            'dimension' => $f->dimension,
            'severity' => $f->severity,
        ])->values()->all();

        return [
            'base' => $this->summary($base),
            'other' => $this->summary($other),
            'score_diff' => $diff,
            'resolved' => $list($otherFindings->diffKeys($baseFindings)),
            'new' => $list($baseFindings->diffKeys($otherFindings)),
            'persistent' => $list($baseFindings->intersectByKeys($otherFindings)),
        ];
    }

    /** Auditoría completa anterior del mismo sitio, si existe. */
    public function previous(Audit $audit): ?Audit
    {
        return Audit::withoutGlobalScopes()
            ->where('site_id', $audit->site_id)
            ->where('status', Audit::STATUS_COMPLETED)
            ->where('id', '!=', $audit->id)
            ->where(fn ($q) => $q->where('created_at', '<', $audit->created_at)
                ->orWhere(fn ($q) => $q->where('created_at', $audit->created_at)->where('id', '<', $audit->id)))
            ->orderByDesc('created_at')->orderByDesc('id')
            ->first();
    }

    /** Hallazgos no descartados y no sugeridos por IA, uno por código, en orden de prioridad. */
    private function comparable(Audit $audit): Collection
    {
        return Finding::withoutGlobalScopes()
            ->where('audit_id', $audit->id)
            ->where('status', '!=', 'dismissed')
            ->where('is_suggestion', false)
            ->get()
            ->sortBy(fn (Finding $f) => [$f->priority_rank ?? PHP_INT_MAX, $f->id])
            ->unique('code')
            ->keyBy('code');
    }

    private function summary(Audit $audit): array
    {
        return [
            'id' => $audit->id,
            'site_id' => $audit->site_id,
            'url' => $audit->url,
            'status' => $audit->status,
            'scores' => $audit->scores,
            'created_at' => $audit->created_at?->toIso8601String(),
            'finished_at' => $audit->finished_at?->toIso8601String(),
        ];
    }
}
