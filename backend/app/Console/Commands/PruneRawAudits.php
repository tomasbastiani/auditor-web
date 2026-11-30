<?php

namespace App\Console\Commands;

use App\Models\Audit;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class PruneRawAudits extends Command
{
    protected $signature = 'audits:prune-raw';

    protected $description = 'Borra el JSON crudo de auditorías viejas, conservando hallazgos, puntajes, capturas y PDF';

    /** Archivos crudos que se eliminan. */
    private const RAW_FILES = ['result.json', 'lighthouse.json', 'page.html', 'checks.json', 'error.json'];

    public function handle(): int
    {
        $days = (int) config('auditor.maintenance.raw_retention_days', 180);
        $disk = Storage::disk(config('auditor.disk'));
        $count = 0;

        Audit::withoutGlobalScopes()
            ->whereNotNull('raw_path')
            ->where('created_at', '<', now()->subDays($days))
            ->chunkById(100, function ($audits) use ($disk, &$count) {
                foreach ($audits as $audit) {
                    foreach (self::RAW_FILES as $f) {
                        $disk->delete($audit->raw_path.'/'.$f);
                    }
                    $audit->forceFill(['raw_path' => null])->save();
                    $count++;
                }
            });

        $this->info("Auditorías depuradas: {$count}");

        return self::SUCCESS;
    }
}
