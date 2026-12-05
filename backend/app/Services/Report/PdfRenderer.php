<?php

namespace App\Services\Report;

use App\Models\Agency;
use App\Models\Audit;
use App\Models\AuditScreenshot;
use App\Services\Browser\BrowserWorker;
use App\Support\ImageEncoder;
use Illuminate\Support\Facades\Storage;

/**
 * Arma el HTML del informe (misma estructura y orden que la vista web) con las capturas y el logo
 * embebidos, y lo convierte en PDF con worker/pdf.js.
 */
class PdfRenderer
{
    public function __construct(
        private ReportBuilder $builder,
        private ReportService $reports,
        private BrowserWorker $worker,
    ) {
    }

    /** Genera el PDF y devuelve su ruta en el disco de auditorías. */
    public function render(Audit $audit): string
    {
        $report = $this->reports->forAudit($audit);
        $agency = Agency::findOrFail($audit->agency_id);
        $disk = Storage::disk(config('auditor.disk'));

        $html = $this->html($audit, (bool) $report->show_costs, $agency);

        $pdfPath = $this->reports->pdfPath($audit);
        $htmlPath = dirname($pdfPath).'/report.html';
        $disk->put($htmlPath, $html);
        try {
            $this->worker->pdf($disk->path($htmlPath), $disk->path($pdfPath), $agency->name, $agency->primary_color ?: '#1E40AF');
        } finally {
            $disk->delete($htmlPath);
        }

        return $pdfPath;
    }

    public function html(Audit $audit, bool $showCosts, Agency $agency): string
    {
        $shots = AuditScreenshot::where('audit_id', $audit->id)->get()->keyBy('device');
        $disk = Storage::disk(config('auditor.disk'));
        $cfg = config('auditor.pdf');

        $data = $this->builder->build($audit, $showCosts, false, function (string $device) use ($shots, $disk, $cfg) {
            $shot = $shots->get($device);
            if (! $shot || ! $disk->exists($shot->path)) {
                return '';
            }
            $maxW = $device === 'mobile' ? $cfg['mobile_width'] : $cfg['desktop_width'];
            $jpeg = ImageEncoder::jpeg($disk->path($shot->path), $maxW, $cfg['screenshot_max_height'], $cfg['jpeg_quality']);

            return $jpeg ? 'data:image/jpeg;base64,'.base64_encode($jpeg) : '';
        });

        return view('reports.pdf', [
            'r' => $data,
            'logo' => $this->logoDataUri($agency),
            'color' => preg_match('/^#[0-9a-fA-F]{6}$/', (string) $agency->primary_color) ? $agency->primary_color : '#1E40AF',
            'fmt' => $this,
            'labels' => trans('report', [], 'es'),
        ])->render();
    }

    private function logoDataUri(Agency $agency): ?string
    {
        $disk = Storage::disk(config('auditor.disk'));
        if (! $agency->logo_path || ! $disk->exists($agency->logo_path)) {
            return null;
        }
        $ext = strtolower(pathinfo($agency->logo_path, PATHINFO_EXTENSION));
        $type = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'svg' => 'image/svg+xml'][$ext] ?? null;

        return $type ? "data:{$type};base64,".base64_encode($disk->get($agency->logo_path)) : null;
    }

    // ─────────────── Formato es-AR para la plantilla ───────────────

    public function number(float|int|null $v): string
    {
        if ($v === null) {
            return '—';
        }
        $decimals = fmod((float) $v, 1.0) === 0.0 ? 0 : (fmod((float) $v * 10, 1.0) === 0.0 ? 1 : 2);

        return number_format((float) $v, $decimals, ',', '.');
    }

    public function hours(float|int|null $min, float|int|null $max): string
    {
        if ($min === null && $max === null) {
            return '—';
        }
        if ((float) $min === (float) $max) {
            return $this->number($min).' h';
        }

        return $this->number($min).'–'.$this->number($max).' h';
    }

    public function money(float|int|null $min, float|int|null $max, string $currency): string
    {
        if ($min === null && $max === null) {
            return '—';
        }
        $symbol = trans('report.currency_symbols', [], 'es')[$currency] ?? $currency;
        $one = fn ($v) => $symbol.' '.$this->number(round((float) $v, 2));

        return (float) $min === (float) $max ? $one($min) : $one($min).' – '.$one($max);
    }

    public function scoreColor(?int $score): string
    {
        return match (true) {
            $score === null => '#9ca3af',
            $score >= 90 => '#15803d',
            $score >= 50 => '#b45309',
            default => '#b91c1c',
        };
    }
}
