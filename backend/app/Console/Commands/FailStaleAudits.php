<?php

namespace App\Console\Commands;

use App\Models\Audit;
use App\Services\Audit\AuditRunner;
use Illuminate\Console\Command;

class FailStaleAudits extends Command
{
    protected $signature = 'audits:fail-stale';

    protected $description = 'Marca como fallidas las auditorías en ejecución hace demasiado tiempo';

    public function handle(AuditRunner $runner): int
    {
        $minutes = (int) config('auditor.maintenance.stale_running_minutes', 10);
        $stale = Audit::withoutGlobalScopes()
            ->where('status', Audit::STATUS_RUNNING)
            ->where('started_at', '<', now()->subMinutes($minutes))
            ->pluck('id');

        foreach ($stale as $id) {
            $runner->markFailed($id, "La auditoría tardó más de {$minutes} minutos y se canceló. Probá reintentarla.");
        }
        $this->info("Auditorías marcadas como fallidas: {$stale->count()}");

        return self::SUCCESS;
    }
}
