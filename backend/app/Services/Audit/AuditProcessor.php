<?php

namespace App\Services\Audit;

use App\Models\Audit;
use App\Models\Finding;
use App\Services\Ai\AiService;
use App\Services\Analyzers\AccessibilityAnalyzer;
use App\Services\Analyzers\AnalyzerResult;
use App\Services\Analyzers\PerformanceAnalyzer;
use App\Services\Analyzers\SecurityAnalyzer;
use App\Services\Analyzers\SeoAnalyzer;
use App\Services\Analyzers\TechAnalyzer;
use App\Services\Findings\FindingBuilder;
use App\Services\Report\ReportPlanner;
use App\Services\Scoring\ScoreCalculator;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Convierte lo medido en hallazgos y puntajes (deterministas), y luego
 * prioriza, costea, arma el roadmap y redacta con IA.
 */
class AuditProcessor
{
    public function __construct(
        private PerformanceAnalyzer $performance,
        private SeoAnalyzer $seo,
        private AccessibilityAnalyzer $accessibility,
        private SecurityAnalyzer $security,
        private TechAnalyzer $tech,
        private FindingBuilder $builder,
        private ScoreCalculator $scores,
        private ReportPlanner $planner,
        private AiService $ai,
    ) {
    }

    public function process(AuditContext $ctx, ?Closure $onStep = null): void
    {
        $audit = $ctx->audit;

        /** @var AnalyzerResult[] $results */
        $results = [
            $this->performance->analyze($ctx),
            $this->seo->analyze($ctx),
            $this->accessibility->analyze($ctx),
            $this->security->analyze($ctx),
            $this->tech->analyze($ctx),
        ];

        DB::transaction(function () use ($audit, $results) {
            $audit->findings()->delete();
            $seen = [];
            foreach ($results as $res) {
                foreach ($res->findings as $draft) {
                    if (isset($seen[$draft['code']])) {
                        continue;
                    }
                    $attrs = $this->builder->build($audit, $res->dimension, $draft);
                    if ($attrs) {
                        Finding::withoutGlobalScopes()->create($attrs);
                        $seen[$draft['code']] = true;
                    }
                }
            }

            $dimScores = [];
            $meta = [];
            foreach ($results as $res) {
                if (in_array($res->dimension, ['performance', 'seo', 'accessibility', 'security'], true)) {
                    $dimScores[$res->dimension] = $res->score;
                }
                $meta[$res->dimension] = $res->meta;
            }

            $audit->forceFill([
                'scores' => $this->scores->withOverall($dimScores),
                'tech_stack' => $meta['tech']['tech_stack'] ?? [],
                'metrics' => [
                    'performance' => $meta['performance']['metrics'] ?? null,
                    'seo' => array_intersect_key($meta['seo'] ?? [], array_flip(['own_score', 'lighthouse_score', 'title', 'description'])),
                    'lighthouse_available' => ! isset($meta['performance']['lighthouse']),
                ],
            ])->save();
        });

        // IA: UX y contenido sobre las capturas (sugerencias)
        $onStep && $onStep(Audit::STEP_AI);
        $this->ai->begin();
        $visual = $this->ai->visual($ctx);
        $this->storeVisual($audit, $visual);

        // Priorización determinista y, sobre el top, redacción y reordenamiento acotado
        $onStep && $onStep(Audit::STEP_REPORT);
        $audit->forceFill(['ai_meta' => null])->save();
        $this->planner->recalculate($audit);

        $top = Finding::withoutGlobalScopes()->where('audit_id', $audit->id)
            ->whereNotNull('priority_rank')->orderBy('priority_rank')
            ->limit((int) config('auditor.ai.top_n'))->get();
        $report = $this->ai->report([
            'domain' => $ctx->host(),
            'url' => $ctx->finalUrl(),
            'scores' => $audit->scores ?? [],
            'top' => $top->map(fn (Finding $f) => [
                'id' => $f->id,
                'rank' => $f->priority_rank,
                'dimension' => $f->dimension,
                'title' => $f->title,
                'business_explanation' => $f->business_explanation,
                'technical_detail' => $f->technical_detail,
                'impact' => $f->impact,
                'effort' => $f->effort,
            ])->all(),
        ]);

        DB::transaction(function () use ($audit, $top, $report, $visual) {
            foreach ($top as $f) {
                $r = $report['rewrites'][$f->id] ?? null;
                if ($r && ($r['title'] !== $f->title || $r['business_explanation'] !== $f->business_explanation)) {
                    $f->forceFill($r + ['evidence' => ($f->evidence ?? []) + ['ai_rewritten' => true]])->save();
                }
            }

            $ledger = $this->ai->ledger();
            $audit->forceFill([
                'executive_summary' => $report['summary'],
                'ai_driver' => $ledger['driver'],
                'ai_tokens_in' => $ledger['tokens_in'],
                'ai_tokens_out' => $ledger['tokens_out'],
                'ai_cost' => $ledger['cost'],
                'ai_meta' => [
                    'model' => $ledger['model'],
                    'tasks' => $ledger['tasks'],
                    'errors' => $ledger['errors'],
                    'ux_justification' => $visual['ux_justification'] ?: null,
                    'content_justification' => $visual['content_justification'] ?: null,
                    'reorder' => $report['reorder'],
                ],
            ])->save();
        });

        // Se vuelve a calcular para aplicar los movimientos de prioridad
        if ($report['reorder']) {
            $this->planner->recalculate($audit);
        }
    }

    /** Guarda los hallazgos de UX y contenido como sugerencias y suma sus puntajes al general. */
    private function storeVisual(Audit $audit, array $visual): void
    {
        DB::transaction(function () use ($audit, $visual) {
            foreach (['ux', 'content'] as $dim) {
                foreach ($visual[$dim] as $s) {
                    $attrs = $this->builder->build($audit, $dim, [
                        'code' => "{$dim}.ai_suggestion",
                        'source' => 'ai',
                        'severity' => FindingBuilder::severityForImpact($s['impact']),
                        'evidence' => ['screenshot' => $s['screenshot'], 'zone' => $s['zone']],
                    ]);
                    if (! $attrs) {
                        continue;
                    }
                    Finding::withoutGlobalScopes()->create([
                        'title' => $s['title'],
                        'business_explanation' => $s['explanation'],
                        'fix_suggestion' => $s['fix'],
                        'impact' => $s['impact'],
                        'effort' => $s['effort'],
                        'is_suggestion' => true,
                    ] + $attrs);
                }
            }

            $scores = $audit->scores ?? [];
            unset($scores['overall'], $scores['ux'], $scores['content']);
            if ($visual['ux_score'] !== null) {
                $scores['ux'] = $visual['ux_score'];
            }
            if ($visual['content_score'] !== null) {
                $scores['content'] = $visual['content_score'];
            }
            $audit->forceFill(['scores' => $this->scores->withOverall($scores)])->save();
        });
    }
}
