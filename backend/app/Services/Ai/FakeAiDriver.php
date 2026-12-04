<?php

namespace App\Services\Ai;

/**
 * Driver sin IA: resultados deterministas armados con plantillas de configuración y con
 * los datos del catálogo. Es el driver por defecto sin API key y el respaldo cuando la IA falla.
 * - visual: sin hallazgos de UX ni de contenido y sin puntajes (esas dimensiones quedan fuera del general)
 * - report: resumen por plantilla, textos del catálogo sin cambios y sin reordenamientos
 */
class FakeAiDriver implements AiDriver
{
    public function name(): string
    {
        return 'fake';
    }

    public function run(AiRequest $request): AiResponse
    {
        return new AiResponse(match ($request->task) {
            AiService::TASK_VISUAL => $this->visual(),
            AiService::TASK_REPORT => $this->report($request->context),
            default => throw new AiException("Tarea de IA desconocida: {$request->task}"),
        });
    }

    private function visual(): array
    {
        return [
            'ux_findings' => [],
            'content_findings' => [],
            'ux_score' => null,
            'content_score' => null,
            'ux_justification' => '',
            'content_justification' => '',
        ];
    }

    private function report(array $ctx): array
    {
        $tpl = config('auditor.ai.fake');
        $top = $ctx['top'] ?? [];

        return [
            'summary' => $this->summary($ctx, $tpl),
            'rewrites' => array_map(fn ($f) => [
                'finding_id' => $f['id'],
                'title' => $f['title'],
                'business_explanation' => $f['business_explanation'],
            ], $top),
            'reorder' => [],
        ];
    }

    private function summary(array $ctx, array $tpl): string
    {
        $scores = $ctx['scores'] ?? [];
        $parts = [];

        if (isset($scores['overall'])) {
            $parts[] = strtr($tpl['summary_intro'], ['{domain}' => $ctx['domain'] ?? '', '{overall}' => $scores['overall']]);
        }

        $dims = array_intersect_key($scores, $tpl['dimension_labels']);
        if (count($dims) >= 2) {
            arsort($dims);
            $best = array_key_first($dims);
            $worst = array_key_last($dims);
            $parts[] = strtr($tpl['summary_best'], [
                '{best_label}' => $tpl['dimension_labels'][$best], '{best}' => $dims[$best],
                '{worst_label}' => $tpl['dimension_labels'][$worst], '{worst}' => $dims[$worst],
            ]);
        }

        $top = $ctx['top'] ?? [];
        if ($top) {
            $titles = array_map(fn ($f) => '«'.rtrim($f['title'], '.').'»', array_slice($top, 0, (int) $tpl['summary_top_titles']));
            $last = array_pop($titles);
            $list = $titles ? implode(', ', $titles).' y '.$last : $last;
            $parts[] = strtr($tpl['summary_top'], ['{count}' => count($top), '{titles}' => $list]);
        } else {
            $parts[] = $tpl['summary_empty'];
        }

        return implode(' ', $parts);
    }
}
