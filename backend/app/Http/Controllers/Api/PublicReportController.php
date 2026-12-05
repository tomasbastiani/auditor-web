<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditScreenshot;
use App\Services\Report\ReportBuilder;
use App\Services\Report\ReportService;
use Illuminate\Support\Facades\Storage;

/** Informe compartido por link: solo lectura, sin datos internos (SPEC 6.8). */
class PublicReportController extends Controller
{
    public function __construct(private ReportService $reports)
    {
    }

    public function show(string $token, ReportBuilder $builder)
    {
        $report = $this->reports->findShared($token);
        if (! $report) {
            return $this->unavailable();
        }

        $data = $builder->build($report->audit, (bool) $report->show_costs, false,
            fn (string $device) => '/api/v1/public/reports/'.$token.'/screenshots/'.$device);

        // Sin datos internos: estado de edición, uso de IA ni mensajes de error
        unset($data['audit']['error_message'], $data['audit']['progress_step'], $data['report']);
        foreach (['top_first', 'top_table'] as $key) {
            $data[$key] = array_map([$this, 'publicFinding'], $data[$key]);
        }
        foreach ($data['findings_by_dimension'] as $dim => $items) {
            $data['findings_by_dimension'][$dim] = array_map([$this, 'publicFinding'], $items);
        }

        $this->reports->recordView($report);

        return response()->json($data, 200, ['Cache-Control' => 'no-store', 'X-Robots-Tag' => 'noindex, nofollow']);
    }

    public function screenshot(string $token, string $device)
    {
        $report = $this->reports->findShared($token);
        if (! $report || ! in_array($device, ['desktop', 'mobile'], true)) {
            return $this->unavailable();
        }
        $shot = AuditScreenshot::where('audit_id', $report->audit_id)->where('device', $device)->first();
        $disk = Storage::disk(config('auditor.disk'));
        abort_unless($shot && $disk->exists($shot->path), 404);

        return response($disk->get($shot->path), 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
            'X-Robots-Tag' => 'noindex',
        ]);
    }

    private function publicFinding(array $f): array
    {
        unset($f['edited'], $f['status'], $f['priority_score']);

        return $f;
    }

    private function unavailable()
    {
        return response()->json(['message' => 'Este informe no está disponible.'], 404);
    }
}
