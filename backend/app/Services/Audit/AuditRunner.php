<?php

namespace App\Services\Audit;

use App\Models\Audit;
use App\Models\AuditScreenshot;
use App\Models\UsageEvent;
use App\Services\Browser\BrowserWorker;
use App\Services\Browser\WorkerException;
use App\Services\Checks\DomainChecks;
use App\Services\Security\SafeHttpClient;
use App\Services\Security\UnsafeUrlException;
use App\Services\UsageService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Orquesta una auditoría completa (sección 3 del SPEC):
 * UrlGuard → BrowserWorker → fetchers → analizadores → priorización → IA → guardar.
 */
class AuditRunner
{
    public function __construct(
        private SafeHttpClient $http,
        private BrowserWorker $worker,
        private DomainChecks $checks,
        private AuditProcessor $processor,
        private UsageService $usage,
    ) {
    }

    public function run(int $auditId): void
    {
        $audit = Audit::withoutGlobalScopes()->find($auditId);
        if (! $audit || $audit->status === Audit::STATUS_COMPLETED) {
            return;
        }

        $started = microtime(true);
        $audit->forceFill([
            'status' => Audit::STATUS_RUNNING,
            'progress_step' => Audit::STEP_OPENING,
            'started_at' => now(),
            'error_message' => null,
        ])->save();

        try {
            $disk = Storage::disk(config('auditor.disk'));
            $dir = $audit->storageDir();
            // Un reintento arranca de cero (sin restos del intento anterior)
            $disk->deleteDirectory($dir);
            $audit->screenshots()->delete();
            $disk->makeDirectory($dir);
            $absDir = $disk->path($dir);

            // 1. UrlGuard + redirects revalidados en cada salto, y headers del documento
            try {
                $first = $this->http->get($audit->url);
            } catch (UnsafeUrlException $e) {
                throw new AuditFailure($e->getMessage());
            } catch (ConnectionException $e) {
                throw new AuditFailure($this->connectionMessage($e));
            }
            $finalUrl = $first['final_url'];

            // 2. Navegador: render, capturas y Lighthouse
            $this->step($audit, Audit::STEP_SPEED);
            try {
                $browser = $this->worker->audit($finalUrl, $absDir);
            } catch (WorkerException $e) {
                throw new AuditFailure($e->getMessage());
            }
            $this->storeScreenshots($audit, $browser);

            // 3. Chequeos de dominio
            $this->step($audit, Audit::STEP_CHECKS);
            $domain = $this->checks->run($browser['final_url'] ?? $finalUrl);
            $domain['php_fetch'] = [
                'status' => $first['response']->status(),
                'chain' => $first['chain'],
                'headers' => array_map(fn ($v) => is_array($v) ? implode(', ', $v) : $v, array_change_key_case($first['response']->headers(), CASE_LOWER)),
            ];
            $disk->put($dir.'/checks.json', json_encode($domain, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

            // 4-6. Analizadores, IA, priorización
            $html = is_file($absDir.'/page.html') ? (string) file_get_contents($absDir.'/page.html') : '';
            $lighthouse = null;
            if (! empty($browser['lighthouse']['ok']) && is_file($absDir.'/lighthouse.json')) {
                $lighthouse = json_decode((string) file_get_contents($absDir.'/lighthouse.json'), true);
            }
            $context = new AuditContext($audit, $browser, $html, $lighthouse, $domain, $absDir);
            $this->processor->process($context, fn (string $step) => $this->step($audit, $step));

            $audit->forceFill([
                'status' => Audit::STATUS_COMPLETED,
                'progress_step' => null,
                'finished_at' => now(),
                'duration_ms' => (int) round((microtime(true) - $started) * 1000),
                'raw_path' => $dir,
            ])->save();

            $this->usage->record($audit->agency_id, UsageEvent::AUDIT_COMPLETED, [
                'audit_id' => $audit->id,
                'duration_ms' => $audit->duration_ms,
                'ai_driver' => $audit->ai_driver,
                'ai_tokens_in' => $audit->ai_tokens_in,
                'ai_tokens_out' => $audit->ai_tokens_out,
                'ai_cost' => $audit->ai_cost,
            ], $audit->requested_by);
        } catch (AuditFailure $e) {
            $this->markFailed($audit->id, $e->getMessage());
        } catch (Throwable $e) {
            $this->markFailed($audit->id, 'Ocurrió un error inesperado al auditar el sitio. Probá reintentarlo.', $e);
        }
    }

    public function markFailed(int $auditId, string $message, ?Throwable $e = null): void
    {
        $audit = Audit::withoutGlobalScopes()->find($auditId);
        if (! $audit || $audit->status === Audit::STATUS_COMPLETED) {
            return;
        }
        if ($e) {
            Log::error('Auditoría fallida', ['audit_id' => $auditId, 'exception' => get_class($e), 'message' => $e->getMessage(), 'file' => $e->getFile().':'.$e->getLine()]);
        }
        $audit->forceFill([
            'status' => Audit::STATUS_FAILED,
            'progress_step' => null,
            'error_message' => $message,
            'finished_at' => now(),
        ])->save();
        $this->usage->record($audit->agency_id, UsageEvent::AUDIT_FAILED, ['audit_id' => $audit->id, 'message' => $message], $audit->requested_by);
    }

    private function step(Audit $audit, string $step): void
    {
        $audit->forceFill(['progress_step' => $step])->save();
    }

    private function storeScreenshots(Audit $audit, array $browser): void
    {
        foreach ($browser['screenshots'] ?? [] as $shot) {
            if (! in_array($shot['device'] ?? '', ['desktop', 'mobile'], true)) {
                continue;
            }
            AuditScreenshot::updateOrCreate(
                ['audit_id' => $audit->id, 'device' => $shot['device']],
                ['path' => $audit->storageDir().'/'.basename($shot['path']), 'width' => (int) $shot['width'], 'height' => (int) $shot['height']]
            );
        }
    }

    private function connectionMessage(ConnectionException $e): string
    {
        $m = $e->getMessage();
        if (str_contains($m, 'timed out') || str_contains($m, 'Operation timed out')) {
            return 'El sitio no respondió en '.(int) config('auditor.security.http_timeout').' segundos.';
        }
        if (str_contains($m, 'Could not resolve host')) {
            return 'No encontramos el dominio. Revisá que esté bien escrito.';
        }
        if (str_contains($m, 'SSL') || str_contains($m, 'certificate')) {
            return 'El certificado de seguridad del sitio no es válido, por eso no pudimos abrirlo.';
        }

        return 'No pudimos conectarnos con el sitio. Puede estar caído o bloqueando visitas automáticas.';
    }
}
