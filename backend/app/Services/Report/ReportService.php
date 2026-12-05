<?php

namespace App\Services\Report;

use App\Models\Agency;
use App\Models\Audit;
use App\Models\Finding;
use App\Models\Report;
use App\Models\UsageEvent;
use App\Services\UsageService;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;

/**
 * Estado del informe de una auditoría: PDF y link público (SPEC 6.8 y 9).
 */
class ReportService
{
    public const PDF_PENDING = 'pending';

    public const PDF_READY = 'ready';

    public const PDF_FAILED = 'failed';

    public function __construct(private UsageService $usage)
    {
    }

    public function forAudit(Audit $audit): Report
    {
        return Report::withoutGlobalScopes()->firstOrCreate(
            ['audit_id' => $audit->id],
            ['agency_id' => $audit->agency_id, 'show_costs' => true, 'view_count' => 0, 'share_enabled' => false],
        );
    }

    /** Datos del informe para la vista interna (estado del PDF y del link). */
    public function meta(Audit $audit): array
    {
        $report = Report::withoutGlobalScopes()->where('audit_id', $audit->id)->first();

        return [
            'pdf_status' => $report?->pdf_status,
            'pdf_generated_at' => $report?->pdf_generated_at?->toIso8601String(),
            'pdf_stale' => $report?->pdf_status === self::PDF_READY && $this->isStale($audit, $report),
            'share_enabled' => (bool) $report?->share_enabled,
            'share_active' => (bool) $report?->isPubliclyAvailable(),
            'share_url' => $report?->share_token ? $this->shareUrl($report->share_token) : null,
            'share_expires_at' => $report?->share_expires_at?->toIso8601String(),
            'show_costs' => $report ? (bool) $report->show_costs : true,
            'view_count' => (int) ($report?->view_count ?? 0),
        ];
    }

    /** Activa el link público (o actualiza sus opciones). Con $regenerate, el link anterior deja de funcionar. */
    public function share(Audit $audit, ?CarbonInterface $expiresAt, bool $showCosts, bool $regenerate, ?int $userId): Report
    {
        $report = $this->forAudit($audit);
        $report->forceFill([
            'share_token' => $regenerate || ! $report->share_token ? $this->newToken() : $report->share_token,
            'share_enabled' => true,
            'share_expires_at' => $expiresAt,
            'show_costs' => $showCosts,
        ])->save();

        $this->usage->record($audit->agency_id, UsageEvent::REPORT_SHARED, [
            'audit_id' => $audit->id,
            'expires_at' => $expiresAt?->toIso8601String(),
            'show_costs' => $showCosts,
            'regenerated' => $regenerate,
        ], $userId);

        return $report;
    }

    public function revoke(Audit $audit): void
    {
        Report::withoutGlobalScopes()->where('audit_id', $audit->id)->update(['share_enabled' => false]);
    }

    /** Informe compartido válido para un token (habilitado, sin vencer y de una auditoría completa). */
    public function findShared(string $token): ?Report
    {
        if (! preg_match('/^[A-Za-z0-9]{32}$/', $token)) {
            return null;
        }
        $report = Report::withoutGlobalScopes()->where('share_token', $token)->first();
        if (! $report || ! $report->isPubliclyAvailable()) {
            return null;
        }
        $audit = Audit::withoutGlobalScopes()->find($report->audit_id);

        return $audit && $audit->status === Audit::STATUS_COMPLETED ? $report->setRelation('audit', $audit) : null;
    }

    public function recordView(Report $report): void
    {
        Report::withoutGlobalScopes()->whereKey($report->id)->increment('view_count');
        $this->usage->record($report->agency_id, UsageEvent::REPORT_VIEWED, ['audit_id' => $report->audit_id]);
    }

    public function shareUrl(string $token): string
    {
        return rtrim((string) config('auditor.frontend_url'), '/').'/informe/'.$token;
    }

    public function pdfPath(Audit $audit): string
    {
        return 'audits/'.$audit->id.'/report.pdf';
    }

    public function pdfFilename(Audit $audit): string
    {
        $domain = Str::slug(str_replace('.', '-', (string) ($audit->site?->domain ?? parse_url($audit->url, PHP_URL_HOST))));
        $date = ($audit->finished_at ?? $audit->created_at)?->format('Y-m-d');

        return "informe-{$domain}-{$date}.pdf";
    }

    /** El PDF quedó viejo si después se editaron hallazgos o la marca de la agencia. */
    private function isStale(Audit $audit, Report $report): bool
    {
        if (! $report->pdf_generated_at) {
            return false;
        }
        $lastFinding = Finding::withoutGlobalScopes()->where('audit_id', $audit->id)->max('updated_at');
        $agencyUpdated = Agency::whereKey($audit->agency_id)->value('updated_at');
        foreach ([$lastFinding, $agencyUpdated] as $t) {
            if ($t && $report->pdf_generated_at->lt(\Illuminate\Support\Carbon::parse($t))) {
                return true;
            }
        }

        return false;
    }

    private function newToken(): string
    {
        do {
            $token = Str::random(32);
        } while (Report::withoutGlobalScopes()->where('share_token', $token)->exists());

        return $token;
    }
}
