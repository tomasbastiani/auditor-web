<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ShareReportRequest;
use App\Jobs\GenerateReportPdfJob;
use App\Models\Audit;
use App\Models\Report;
use App\Services\Report\AuditComparator;
use App\Services\Report\ReportService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/** PDF, link público y comparación de auditorías (vista interna). */
class ReportController extends Controller
{
    public function __construct(private ReportService $reports)
    {
    }

    public function compare(Audit $audit, Audit $other, AuditComparator $comparator)
    {
        $this->authorize('view', $audit);
        $this->authorize('view', $other);
        if ($audit->site_id !== $other->site_id) {
            throw ValidationException::withMessages(['other' => 'Solo se pueden comparar auditorías del mismo sitio.']);
        }
        if ($audit->id === $other->id) {
            throw ValidationException::withMessages(['other' => 'Elegí dos auditorías distintas.']);
        }
        if ($audit->status !== Audit::STATUS_COMPLETED || $other->status !== Audit::STATUS_COMPLETED) {
            throw ValidationException::withMessages(['other' => 'Solo se pueden comparar auditorías completas.']);
        }

        return response()->json($comparator->compare($audit, $other));
    }

    /** Genera o regenera el PDF en la cola. */
    public function generatePdf(Request $request, Audit $audit)
    {
        $this->authorize('view', $audit);
        $this->ensureCompleted($audit);

        $report = $this->reports->forAudit($audit);
        $report->forceFill(['pdf_status' => ReportService::PDF_PENDING])->save();
        GenerateReportPdfJob::dispatch($audit->id, $request->user()->id);

        return response()->json($this->reports->meta($audit), 202);
    }

    public function downloadPdf(Audit $audit)
    {
        $this->authorize('view', $audit);
        $report = Report::where('audit_id', $audit->id)->first();
        $disk = Storage::disk(config('auditor.disk'));
        if (! $report || $report->pdf_status !== ReportService::PDF_READY || ! $report->pdf_path || ! $disk->exists($report->pdf_path)) {
            return response()->json(['message' => 'El PDF todavía no está generado.'], 404);
        }

        return response($disk->get($report->pdf_path), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$this->reports->pdfFilename($audit->loadMissing('site')).'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function share(ShareReportRequest $request, Audit $audit)
    {
        $this->authorize('update', $audit);
        $this->ensureCompleted($audit);

        $expires = $request->filled('expires_at') ? Carbon::parse($request->input('expires_at')) : null;
        $this->reports->share($audit, $expires, $request->boolean('show_costs', true), $request->boolean('regenerate'), $request->user()->id);

        return response()->json($this->reports->meta($audit));
    }

    public function revoke(Audit $audit)
    {
        $this->authorize('update', $audit);
        $this->reports->revoke($audit);

        return response()->json($this->reports->meta($audit));
    }

    private function ensureCompleted(Audit $audit): void
    {
        if ($audit->status !== Audit::STATUS_COMPLETED) {
            throw ValidationException::withMessages(['audit' => 'El informe está disponible cuando la auditoría termina.']);
        }
    }
}
