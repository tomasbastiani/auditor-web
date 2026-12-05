<?php

namespace App\Services\Browser;

use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

/**
 * Ejecuta worker/audit.js y worker/pdf.js como procesos de Node.
 */
class NodeBrowserWorker implements BrowserWorker
{
    public function audit(string $url, string $absoluteOutDir): array
    {
        $timeout = (int) config('auditor.worker.timeout');
        if (! is_dir($absoluteOutDir)) {
            mkdir($absoluteOutDir, 0775, true);
        }

        $args = [
            config('auditor.worker.node_binary'),
            $this->script('audit.js'),
            '--url='.$url,
            '--out='.$absoluteOutDir,
            '--timeout='.(($timeout - 5) * 1000),
            '--nav-timeout='.((int) config('auditor.worker.nav_timeout') * 1000),
            '--user-agent='.config('auditor.security.user_agent'),
            '--max-html-bytes='.(int) config('auditor.security.max_html_bytes'),
        ];
        if (config('auditor.security.allow_private_hosts')) {
            $args[] = '--allow-private';
        }

        $this->run($args, $timeout, $absoluteOutDir);

        $resultFile = $absoluteOutDir.DIRECTORY_SEPARATOR.'result.json';
        if (! is_file($resultFile)) {
            throw new WorkerException('El análisis del navegador no generó resultados.', 'no_result');
        }
        $data = json_decode((string) file_get_contents($resultFile), true);
        if (! is_array($data)) {
            throw new WorkerException('El análisis del navegador devolvió un resultado inválido.', 'bad_result');
        }

        return $data;
    }

    public function pdf(string $absoluteHtmlPath, string $absolutePdfPath, string $brand, string $color): void
    {
        $this->run([
            config('auditor.worker.node_binary'),
            $this->script('pdf.js'),
            '--in='.$absoluteHtmlPath,
            '--out='.$absolutePdfPath,
            '--brand='.$brand,
            '--color='.$color,
        ], (int) config('auditor.worker.pdf_timeout'), null, 'El PDF tardó demasiado en generarse.');

        if (! is_file($absolutePdfPath)) {
            throw new WorkerException('No se pudo generar el PDF.', 'pdf_missing');
        }
    }

    private function run(array $args, int $timeout, ?string $outDir, ?string $timeoutMessage = null): void
    {
        $process = new Process($args, $this->workerPath(), null, null, $timeout);
        try {
            $process->run();
        } catch (ProcessTimedOutException) {
            $process->stop(0);
            throw new WorkerException($timeoutMessage ?? "El sitio no respondió en {$timeout} segundos.", 'timeout');
        }

        if (! $process->isSuccessful()) {
            $error = null;
            if ($outDir && is_file($outDir.DIRECTORY_SEPARATOR.'error.json')) {
                $error = json_decode((string) file_get_contents($outDir.DIRECTORY_SEPARATOR.'error.json'), true);
            }
            if (! $error) {
                $error = json_decode(trim($process->getErrorOutput()), true);
            }
            Log::warning('Worker de navegador terminó con error', [
                'exit_code' => $process->getExitCode(),
                'error_code' => $error['error_code'] ?? null,
                'stderr' => mb_substr($process->getErrorOutput(), 0, 1500),
            ]);
            $message = $error['message'] ?? 'El análisis del navegador falló.';
            if (($error['error_code'] ?? null) === 'timeout') {
                $message = 'El sitio no respondió a tiempo ('.(int) config('auditor.worker.nav_timeout').' segundos).';
            }

            throw new WorkerException($message, $error['error_code'] ?? 'process_error');
        }
    }

    private function workerPath(): string
    {
        return realpath(config('auditor.worker.path')) ?: config('auditor.worker.path');
    }

    private function script(string $name): string
    {
        return $this->workerPath().DIRECTORY_SEPARATOR.$name;
    }
}
