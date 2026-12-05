<?php

namespace App\Services;

use App\Http\Resources\AuditResource;
use App\Models\Agency;
use App\Models\Audit;
use App\Models\Finding;
use App\Models\FindingType;
use App\Models\Report;
use App\Models\Site;
use App\Services\Report\ReportService;
use Illuminate\Support\Collection;

/**
 * Métricas del panel (SPEC 8.5). El promedio, la distribución y los problemas frecuentes
 * se calculan sobre la última auditoría completa de cada sitio: es la foto actual de la cartera.
 */
class DashboardService
{
    public function __construct(private UsageService $usage, private ReportService $reports)
    {
    }

    public function forAgency(Agency $agency): array
    {
        $cfg = config('auditor.dashboard');
        [$from, $to] = $this->usage->monthRange($agency);
        $latest = $this->latestPerSite($agency);

        $overall = $latest->map(fn (Audit $a) => $a->scores['overall'] ?? null)->filter(fn ($v) => $v !== null)->values();
        $distribution = array_fill_keys(array_keys($cfg['score_ranges']), 0);
        foreach ($overall as $score) {
            foreach ($cfg['score_ranges'] as $key => [$min, $max]) {
                if ($score >= $min && $score <= $max) {
                    $distribution[$key]++;
                    break;
                }
            }
        }

        $monthAudits = fn () => Audit::withoutGlobalScopes()->where('agency_id', $agency->id)->whereBetween('created_at', [$from, $to]);

        return [
            'month' => ['used' => $this->usage->auditsThisMonth($agency), 'limit' => (int) $agency->monthly_audit_limit],
            'sites_count' => Site::withoutGlobalScopes()->where('agency_id', $agency->id)->count(),
            'audited_sites' => $latest->count(),
            'average_overall' => $overall->isEmpty() ? null : (int) round($overall->avg()),
            'distribution' => $distribution,
            'top_problems' => $this->topProblems($agency, $latest, (int) $cfg['top_problems']),
            'shared_links' => $this->sharedLinks($agency, (int) $cfg['shared_links']),
            'ai_cost_month' => round((float) $monthAudits()->sum('ai_cost'), 4),
            'ai_tokens_month' => [
                'in' => (int) $monthAudits()->sum('ai_tokens_in'),
                'out' => (int) $monthAudits()->sum('ai_tokens_out'),
            ],
            'recent_audits' => AuditResource::collection(
                Audit::withoutGlobalScopes()->where('agency_id', $agency->id)
                    ->with(['site' => fn ($q) => $q->withoutGlobalScopes()])
                    ->orderByDesc('created_at')->orderByDesc('id')
                    ->limit((int) $cfg['recent_audits'])->get()
            )->resolve(),
        ];
    }

    /** @return Collection<int, Audit> última auditoría completa de cada sitio */
    private function latestPerSite(Agency $agency): Collection
    {
        return Audit::withoutGlobalScopes()
            ->where('agency_id', $agency->id)
            ->where('status', Audit::STATUS_COMPLETED)
            ->orderByDesc('created_at')->orderByDesc('id')
            ->get(['id', 'site_id', 'scores', 'created_at'])
            ->unique('site_id')
            ->values();
    }

    /** Problemas más frecuentes: en cuántos sitios aparece cada código (sin descartados ni sugerencias de IA). */
    private function topProblems(Agency $agency, Collection $latest, int $limit): array
    {
        if ($latest->isEmpty()) {
            return [];
        }
        $ids = $latest->pluck('id');
        $rows = Finding::withoutGlobalScopes()
            ->whereIn('audit_id', $ids)
            ->where('status', '!=', 'dismissed')
            ->where('is_suggestion', false)
            ->selectRaw('code, COUNT(DISTINCT audit_id) as sites')
            ->groupBy('code')
            ->orderByDesc('sites')->orderBy('code')
            ->limit($limit)
            ->get();
        $titles = FindingType::withoutGlobalScopes()->where('agency_id', $agency->id)
            ->whereIn('code', $rows->pluck('code'))->pluck('default_title', 'code');

        return $rows->map(fn ($r) => [
            'code' => $r->code,
            'title' => $titles[$r->code] ?? Finding::withoutGlobalScopes()->whereIn('audit_id', $ids)->where('code', $r->code)->value('title'),
            'count' => (int) $r->sites,
        ])->all();
    }

    private function sharedLinks(Agency $agency, int $limit): array
    {
        return Report::withoutGlobalScopes()
            ->where('agency_id', $agency->id)
            ->where('share_enabled', true)
            ->whereNotNull('share_token')
            ->where(fn ($q) => $q->whereNull('share_expires_at')->orWhere('share_expires_at', '>', now()))
            ->with(['audit' => fn ($q) => $q->withoutGlobalScopes()->with(['site' => fn ($s) => $s->withoutGlobalScopes()])])
            ->orderByDesc('view_count')->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->map(fn (Report $r) => [
                'audit_id' => (int) $r->audit_id,
                'domain' => $r->audit?->site?->domain,
                'view_count' => (int) $r->view_count,
                'share_url' => $this->reports->shareUrl($r->share_token),
                'expires_at' => $r->share_expires_at?->toIso8601String(),
            ])->all();
    }
}
