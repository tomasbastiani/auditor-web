<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\FindingUpdateRequest;
use App\Models\Audit;
use App\Models\Finding;
use App\Services\Report\ReportBuilder;
use App\Services\Report\ReportPlanner;
use Illuminate\Validation\ValidationException;

class FindingController extends Controller
{
    /** Edita un hallazgo y devuelve la auditoría con el informe recalculado. */
    public function update(FindingUpdateRequest $request, Finding $finding, ReportPlanner $planner, ReportBuilder $reports)
    {
        $this->authorize('update', $finding);

        $data = $request->validated();
        $min = (float) ($data['hours_min'] ?? $finding->hours_min);
        $max = (float) ($data['hours_max'] ?? $finding->hours_max);
        if ($max < $min) {
            throw ValidationException::withMessages(['hours_max' => 'Las horas máximas no pueden ser menos que las mínimas.']);
        }

        $finding->fill($data);
        if ($finding->isDirty()) {
            $finding->edited_by = $request->user()->id;
            $finding->save();
        }

        $audit = Audit::with('site', 'screenshots')->findOrFail($finding->audit_id);
        $planner->recalculate($audit);

        return AuditController::detail($audit, $reports);
    }
}
