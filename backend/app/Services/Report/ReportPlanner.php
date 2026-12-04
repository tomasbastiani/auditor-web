<?php

namespace App\Services\Report;

use App\Models\Agency;
use App\Models\Audit;
use App\Models\Finding;
use App\Models\RoadmapItem;
use Illuminate\Support\Facades\DB;

/**
 * Recalcula prioridad, costos y roadmap de una auditoría (o de todas las de una agencia).
 * Se llama al terminar el análisis, al editar un hallazgo y al cambiar tarifa o capacidad.
 */
class ReportPlanner
{
    public function __construct(
        private Prioritizer $prioritizer,
        private CostEstimator $costs,
        private RoadmapBuilder $roadmap,
        private RankAdjuster $adjuster,
    ) {
    }

    public function recalculate(Audit $audit): void
    {
        $agency = Agency::findOrFail($audit->agency_id);

        DB::transaction(function () use ($audit, $agency) {
            $findings = Finding::withoutGlobalScopes()->where('audit_id', $audit->id)->orderBy('id')->get();

            $ranked = $this->prioritizer->apply($findings);
            // Movimientos de prioridad propuestos por la IA (acotados)
            $ranked = $this->adjuster->apply($ranked, $audit->ai_meta['reorder'] ?? []);
            $this->costs->apply($findings, $agency);
            foreach ($findings as $f) {
                if ($f->isDirty()) {
                    $f->save();
                }
            }

            RoadmapItem::where('audit_id', $audit->id)->delete();
            $now = now();
            $rows = array_map(fn ($r) => $r + ['audit_id' => $audit->id, 'created_at' => $now, 'updated_at' => $now],
                $this->roadmap->plan($ranked, (int) $agency->weekly_capacity_hours));
            if ($rows) {
                RoadmapItem::insert($rows);
            }
        });
    }

    /** Recalcula todas las auditorías completas de la agencia (por ejemplo, al cambiar la tarifa). */
    public function recalculateAgency(Agency $agency): int
    {
        $count = 0;
        Audit::withoutGlobalScopes()
            ->where('agency_id', $agency->id)
            ->where('status', Audit::STATUS_COMPLETED)
            ->select('id', 'agency_id', 'ai_meta')
            ->chunkById(50, function ($audits) use (&$count) {
                foreach ($audits as $audit) {
                    $this->recalculate($audit);
                    $count++;
                }
            });

        return $count;
    }
}
