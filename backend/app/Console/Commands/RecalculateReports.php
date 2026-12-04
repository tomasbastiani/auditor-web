<?php

namespace App\Console\Commands;

use App\Models\Agency;
use App\Services\Report\ReportPlanner;
use Illuminate\Console\Command;

/** Recalcula prioridad, costos y roadmap de las auditorías completas (por ejemplo, después de actualizar la app). */
class RecalculateReports extends Command
{
    protected $signature = 'audits:recalculate {--agency= : ID de una agencia (por defecto, todas)}';

    protected $description = 'Recalcula prioridad, costos y roadmap de las auditorías completas';

    public function handle(ReportPlanner $planner): int
    {
        $agencies = Agency::query()->when($this->option('agency'), fn ($q, $id) => $q->whereKey($id))->get();
        $total = 0;
        foreach ($agencies as $agency) {
            $total += $planner->recalculateAgency($agency);
        }
        $this->info("Auditorías recalculadas: {$total}");

        return self::SUCCESS;
    }
}
