<?php

namespace App\Jobs;

use App\Models\Audit;
use App\Models\Report;
use App\Models\UsageEvent;
use App\Services\Browser\WorkerException;
use App\Services\Report\PdfRenderer;
use App\Services\Report\ReportService;
use App\Services\UsageService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Genera el PDF del informe con worker/pdf.js (SPEC 9). */
class GenerateReportPdfJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout;

    public function __construct(public int $auditId, public ?int $userId = null)
    {
        $this->timeout = (int) config('auditor.worker.pdf_timeout') + 60;
    }

    public function handle(PdfRenderer $renderer, UsageService $usage): void
    {
        $audit = Audit::withoutGlobalScopes()->find($this->auditId);
        if (! $audit || $audit->status !== Audit::STATUS_COMPLETED) {
            return;
        }

        try {
            $path = $renderer->render($audit);
        } catch (WorkerException $e) {
            $this->markFailed($e);

            return;
        }

        Report::withoutGlobalScopes()->where('audit_id', $audit->id)->update([
            'pdf_path' => $path,
            'pdf_status' => ReportService::PDF_READY,
            'pdf_generated_at' => now(),
        ]);
        $usage->record($audit->agency_id, UsageEvent::REPORT_PDF_GENERATED, ['audit_id' => $audit->id], $this->userId);
    }

    public function failed(Throwable $e): void
    {
        $this->markFailed($e);
    }

    private function markFailed(Throwable $e): void
    {
        Log::warning('No se pudo generar el PDF', ['audit_id' => $this->auditId, 'exception' => get_class($e), 'message' => $e->getMessage()]);
        Report::withoutGlobalScopes()->where('audit_id', $this->auditId)->update(['pdf_status' => ReportService::PDF_FAILED]);
    }
}
