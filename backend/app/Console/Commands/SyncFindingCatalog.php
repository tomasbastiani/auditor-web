<?php

namespace App\Console\Commands;

use App\Models\Agency;
use App\Services\AgencyProvisioner;
use Illuminate\Console\Command;

class SyncFindingCatalog extends Command
{
    protected $signature = 'catalog:sync';

    protected $description = 'Agrega a cada agencia los tipos de hallazgo nuevos del catálogo por defecto (no pisa ediciones)';

    public function handle(AgencyProvisioner $provisioner): int
    {
        foreach (Agency::all() as $agency) {
            $n = $provisioner->copyCatalog($agency);
            $this->line("{$agency->name}: {$n} tipos nuevos");
        }

        return self::SUCCESS;
    }
}
