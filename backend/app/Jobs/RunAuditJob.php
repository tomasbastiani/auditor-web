<?php

namespace App\Jobs;

use App\Services\Audit\AuditRunner;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

class RunAuditJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout;

    public function __construct(public int $auditId)
    {
        $this->timeout = (int) config('auditor.worker.timeout') + 120;
    }

    public function handle(AuditRunner $runner): void
    {
        $runner->run($this->auditId);
    }

    public function failed(Throwable $e): void
    {
        app(AuditRunner::class)->markFailed($this->auditId, 'La auditoría se interrumpió. Probá reintentarla.', $e);
    }
}
