<?php

namespace App\Services\Report;

use App\Http\Resources\AgencyResource;
use App\Http\Resources\AuditResource;
use App\Http\Resources\FindingResource;
use App\Models\Agency;
use App\Models\Audit;
use App\Models\Finding;
use App\Models\RoadmapItem;
use Closure;
use Illuminate\Support\Collection;

/**
 * Arma los datos del informe en el orden de la sección 8.3 del SPEC.
 * La misma estructura sirve para la vista interna, el link público y el PDF.
 */
class ReportBuilder
{
    /** Orden de las dimensiones en el detalle del informe. */
    public const DIMENSIONS = ['performance', 'seo', 'accessibility', 'security', 'ux', 'content', 'marketing', 'tech'];

    public function __construct(
        private AuditComparator $comparator,
        private ReportService $reports,
    ) {
    }

    /**
     * @param  bool  $internal  la vista interna incluye los hallazgos descartados (para poder restaurarlos), el estado del PDF y del link
     * @param  Closure|null  $screenshotUrl  fn (string $device): string; por defecto, URL firmada de la vista interna
     */
    public function build(Audit $audit, bool $showCosts = true, bool $internal = true, ?Closure $screenshotUrl = null): array
    {
        $screenshotUrl ??= fn (string $device) => AuditResource::screenshotUrl($audit->id, $device);
        $audit->loadMissing('site', 'screenshots');
        $agency = Agency::findOrFail($audit->agency_id);
        $topFirst = (int) config('auditor.report.top_first', 5);
        $topTable = (int) config('auditor.report.top_table', 10);

        /** @var Collection<int, Finding> $all */
        $all = Finding::withoutGlobalScopes()->where('audit_id', $audit->id)->get();
        $visible = $internal ? $all : $all->where('status', '!=', 'dismissed');
        $ranked = $all->whereNotNull('priority_rank')->sortBy('priority_rank')->values();

        $res = fn (Collection $c) => $c->map(function (Finding $f) use ($showCosts) {
            $r = new FindingResource($f);
            $r->showCosts = $showCosts;

            return $r->resolve();
        })->values()->all();

        $byDimension = [];
        foreach (self::DIMENSIONS as $dim) {
            $items = $visible->where('dimension', $dim)
                ->sortBy(fn (Finding $f) => [$f->priority_rank === null ? 1 : 0, $f->priority_rank ?? 0, $f->id])
                ->values();
            if ($items->isNotEmpty()) {
                $byDimension[$dim] = $res($items);
            }
        }

        $agencyData = (new AgencyResource($agency))->resolve();

        return [
            'audit' => [
                'id' => $audit->id,
                'site_id' => $audit->site_id,
                'url' => $audit->url,
                'domain' => $audit->site?->domain,
                'status' => $audit->status,
                'progress_step' => $audit->progress_step,
                'error_message' => $audit->error_message,
                'scores' => $audit->scores,
                'created_at' => $audit->created_at?->toIso8601String(),
                'started_at' => $audit->started_at?->toIso8601String(),
                'finished_at' => $audit->finished_at?->toIso8601String(),
                'duration_ms' => $audit->duration_ms,
                'executive_summary' => $audit->executive_summary,
                'ai_driver' => $audit->ai_driver,
                'tech_stack' => $audit->tech_stack ?? [],
            ],
            'agency' => array_intersect_key($agencyData, array_flip(['name', 'logo_url', 'primary_color', 'contact_email', 'contact_phone', 'website', 'currency'])),
            'site' => ['id' => $audit->site_id, 'domain' => $audit->site?->domain, 'label' => $audit->site?->label],
            'screenshots' => $audit->screenshots->map(fn ($s) => [
                'device' => $s->device, 'width' => $s->width, 'height' => $s->height,
                'url' => $screenshotUrl($s->device),
            ])->values()->all(),
            'top_first' => $res($ranked->take($topFirst)),
            'top_table' => $res($ranked->take($topTable)),
            'findings_by_dimension' => $byDimension,
            'roadmap' => $this->roadmap($audit, $ranked),
            'roadmap_capacity' => (int) $agency->weekly_capacity_hours,
            'comparison' => ($prev = $this->comparator->previous($audit)) ? $this->comparator->compare($audit, $prev) : null,
            'show_costs' => $showCosts,
            'totals' => [
                'count' => $ranked->count(),
                'hours_min' => round($ranked->sum('hours_min'), 2),
                'hours_max' => round($ranked->sum('hours_max'), 2),
                'cost_min' => $showCosts ? round($ranked->sum('cost_min'), 2) : null,
                'cost_max' => $showCosts ? round($ranked->sum('cost_max'), 2) : null,
            ],
            'ai' => $this->ai($audit, $internal),
            'disclaimer' => $this->disclaimer($audit, $agency),
            'report' => $internal ? $this->reports->meta($audit) : null,
        ];
    }

    /** Qué hizo la IA en esta auditoría: origen de los textos, justificaciones y movimientos de prioridad. */
    private function ai(Audit $audit, bool $internal): array
    {
        $meta = $audit->ai_meta ?? [];
        $tasks = $meta['tasks'] ?? [];
        $sources = array_column($tasks, 'source');

        $data = [
            'driver' => $audit->ai_driver,
            // true si al menos una tarea la resolvió la IA (y no el driver fake o el respaldo)
            'used' => in_array('anthropic', $sources, true),
            'summary_by_ai' => ($tasks['report']['source'] ?? null) === 'anthropic',
            'ux_justification' => $meta['ux_justification'] ?? null,
            'content_justification' => $meta['content_justification'] ?? null,
            'reorder' => array_values(array_map(fn ($m) => [
                'finding_id' => (int) $m['finding_id'], 'delta' => (int) $m['delta'], 'reason' => (string) $m['reason'],
            ], $meta['reorder'] ?? [])),
        ];
        if ($internal) {
            $data += [
                'model' => $meta['model'] ?? null,
                'tokens_in' => (int) $audit->ai_tokens_in,
                'tokens_out' => (int) $audit->ai_tokens_out,
                'cost_usd' => (float) $audit->ai_cost,
                'fallbacks' => count(array_filter($sources, fn ($s) => $s === 'fallback')),
            ];
        }

        return $data;
    }

    /** @param  Collection<int, Finding>  $ranked */
    private function roadmap(Audit $audit, Collection $ranked): array
    {
        $byId = $ranked->keyBy('id');
        $items = RoadmapItem::where('audit_id', $audit->id)->orderBy('sort_order')->get();

        $weeks = [];
        foreach ($items as $item) {
            $f = $byId->get($item->finding_id);
            if (! $f) {
                continue;
            }
            $w = $item->week_number;
            $weeks[$w] ??= [
                'week' => $w,
                'label' => $w === RoadmapItem::LATER ? 'Más adelante' : 'Semana '.$w,
                'hours' => 0.0,
                'items' => [],
            ];
            $weeks[$w]['hours'] = round($weeks[$w]['hours'] + $f->hours_max, 2);
            $weeks[$w]['items'][] = [
                'finding_id' => $f->id,
                'title' => $f->title,
                'hours_max' => $f->hours_max,
                'priority_rank' => $f->priority_rank,
            ];
        }

        // Semanas en orden y "Más adelante" al final
        uksort($weeks, fn ($a, $b) => ($a === RoadmapItem::LATER ? PHP_INT_MAX : $a) <=> ($b === RoadmapItem::LATER ? PHP_INT_MAX : $b));

        return array_values($weeks);
    }

    private function disclaimer(Audit $audit, Agency $agency): string
    {
        $date = ($audit->finished_at ?? $audit->created_at)?->copy()->timezone($agency->timezone ?: config('app.timezone'))->format('d/m/Y');

        return str_replace('{fecha}', (string) $date, (string) config('auditor.report.disclaimer'));
    }
}
