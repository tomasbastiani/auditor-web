<?php

namespace App\Services\Report;

use App\Models\Agency;
use App\Models\Finding;
use Illuminate\Support\Collection;

/** Costo = horas × tarifa por hora de la agencia. Siempre es un rango (mínimo y máximo). */
class CostEstimator
{
    /** @param  Collection<int, Finding>  $findings */
    public function apply(Collection $findings, Agency $agency): void
    {
        $rate = (float) $agency->hourly_rate;
        foreach ($findings as $f) {
            $f->cost_min = round($f->hours_min * $rate, 2);
            $f->cost_max = round($f->hours_max * $rate, 2);
        }
    }
}
