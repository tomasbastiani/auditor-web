<?php

namespace App\Services\Audit;

use App\Models\Audit;
use Closure;

/**
 * Convierte lo medido en hallazgos, puntajes, priorización, roadmap y textos.
 * (Se completa en las etapas 4 a 6.)
 */
class AuditProcessor
{
    public function process(AuditContext $ctx, ?Closure $onStep = null): void
    {
        $onStep && $onStep(Audit::STEP_REPORT);
    }
}
