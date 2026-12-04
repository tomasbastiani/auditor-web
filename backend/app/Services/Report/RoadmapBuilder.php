<?php

namespace App\Services\Report;

use App\Models\Finding;
use App\Models\RoadmapItem;
use Illuminate\Support\Collection;

/**
 * Reparte los hallazgos rankeados en semanas según la capacidad semanal (usando hours_max).
 * Se respeta el orden de prioridad: un hallazgo nunca se adelanta a otro de mayor prioridad.
 * Si un hallazgo solo supera la capacidad, ocupa una semana entera para él.
 * Después de la última semana (máximo configurable), lo que sobra va a "Más adelante" (semana 0).
 */
class RoadmapBuilder
{
    /**
     * @param  Collection<int, Finding>  $ranked  hallazgos en orden de prioridad
     * @return array<int, array{week_number: int, finding_id: int, sort_order: int}>
     */
    public function plan(Collection $ranked, int $weeklyCapacity): array
    {
        $capacity = max(1, $weeklyCapacity);
        $maxWeeks = max(1, (int) config('auditor.report.roadmap_max_weeks', 8));

        $rows = [];
        $week = 1;
        $used = 0.0;
        $order = 0;

        foreach ($ranked as $f) {
            $hours = (float) $f->hours_max;
            if ($week !== RoadmapItem::LATER && $used > 0 && $used + $hours > $capacity) {
                $week++;
                $used = 0.0;
                if ($week > $maxWeeks) {
                    $week = RoadmapItem::LATER;
                }
            }
            if ($week !== RoadmapItem::LATER) {
                $used += $hours;
            }
            $rows[] = ['week_number' => $week, 'finding_id' => $f->id, 'sort_order' => ++$order];
        }

        return $rows;
    }
}
