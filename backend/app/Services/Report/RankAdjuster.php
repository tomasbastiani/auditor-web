<?php

namespace App\Services\Report;

use Illuminate\Support\Collection;

/**
 * Aplica los movimientos de prioridad propuestos por la IA sobre el ranking determinista.
 * Solo aplica movimientos válidos: hallazgo dentro del top, hasta N posiciones y sin salir del top.
 * Se aplica en cada recálculo, así los movimientos sobreviven a las ediciones (y se ignoran si ya no aplican).
 */
class RankAdjuster
{
    /**
     * @param  Collection  $ranked  hallazgos en orden de prioridad
     * @param  array<int, array{finding_id: int, delta: int}>  $moves
     * @return Collection el ranking ajustado, con priority_rank actualizado
     */
    public function apply(Collection $ranked, array $moves): Collection
    {
        if (! $moves) {
            return $ranked;
        }

        $topN = min((int) config('auditor.ai.top_n'), $ranked->count());
        $maxShift = (int) config('auditor.ai.max_reorder_positions');
        $list = $ranked->values()->all();
        $applied = [];

        foreach ($moves as $move) {
            $id = (int) ($move['finding_id'] ?? 0);
            $delta = (int) ($move['delta'] ?? 0);
            if ($delta === 0 || abs($delta) > $maxShift || isset($applied[$id])) {
                continue;
            }
            $pos = null;
            foreach (array_slice($list, 0, $topN) as $i => $f) {
                if ((int) $f->id === $id) {
                    $pos = $i;
                    break;
                }
            }
            $target = $pos === null ? -1 : $pos + $delta;
            if ($target < 0 || $target >= $topN) {
                continue;
            }
            $item = array_splice($list, $pos, 1);
            array_splice($list, $target, 0, $item);
            $applied[$id] = true;
        }

        foreach ($list as $i => $f) {
            $f->priority_rank = $i + 1;
        }

        return collect($list);
    }
}
