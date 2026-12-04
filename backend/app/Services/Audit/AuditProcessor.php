<?php

namespace App\Services\Audit;

use App\Models\Audit;
use App\Models\Finding;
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

        $onStep && $onStep(Audit::STEP_REPORT);
        $this->planner->recalculate($audit);
    }
}
