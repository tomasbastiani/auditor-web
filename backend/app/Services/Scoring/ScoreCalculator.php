<?php

namespace App\Services\Scoring;

/**
 * Puntaje general: promedio ponderado de las dimensiones con puntaje.
 * Si alguna dimensión no tiene puntaje (por ejemplo UX y contenido sin IA), se renormaliza.
 */
class ScoreCalculator
{
    /** @param  array<string, int|float|null>  $scores */
    public function overall(array $scores): ?int
    {
        $weights = config('auditor.overall_weights');
        $sum = 0.0;
        $wsum = 0.0;
        foreach ($weights as $dim => $w) {
            $s = $scores[$dim] ?? null;
            if ($s === null || $w <= 0) {
                continue;
            }
            $sum += $s * $w;
            $wsum += $w;
        }

        return $wsum > 0 ? (int) round($sum / $wsum) : null;
    }

    /** Devuelve el JSON de puntajes completo, con "overall" recalculado. */
    public function withOverall(array $scores): array
    {
        $scores = array_filter($scores, fn ($v) => $v !== null);
        $scores = array_map(fn ($v) => (int) max(0, min(100, round($v))), $scores);

        return ['overall' => $this->overall($scores)] + $scores;
    }
}
