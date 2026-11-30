<?php

namespace App\Services\Analyzers;

use App\Services\Audit\AuditContext;

/**
 * Accesibilidad: puntaje = categoría de Lighthouse (axe). Hallazgos agrupados por tipo,
 * con cantidad de elementos afectados y ejemplos de selectores.
 */
class AccessibilityAnalyzer implements Analyzer
{
    /** Auditoría de Lighthouse → código del catálogo. */
    public const MAP = [
        'color-contrast' => 'a11y.color_contrast',
        'label' => 'a11y.form_labels',
        'select-name' => 'a11y.form_labels',
        'input-button-name' => 'a11y.button_names',
        'button-name' => 'a11y.button_names',
        'link-name' => 'a11y.link_names',
        'image-alt' => 'a11y.image_alt',
        'input-image-alt' => 'a11y.image_alt',
        'html-has-lang' => 'a11y.html_lang',
        'html-lang-valid' => 'a11y.html_lang',
        'tabindex' => 'a11y.focus_order',
        'aria-allowed-attr' => 'a11y.aria_invalid',
        'aria-required-attr' => 'a11y.aria_invalid',
        'aria-valid-attr' => 'a11y.aria_invalid',
        'aria-valid-attr-value' => 'a11y.aria_invalid',
        'aria-roles' => 'a11y.aria_invalid',
        'aria-hidden-focus' => 'a11y.aria_invalid',
        'aria-required-children' => 'a11y.aria_invalid',
        'aria-required-parent' => 'a11y.aria_invalid',
    ];

    public function analyze(AuditContext $ctx): AnalyzerResult
    {
        $r = new AnalyzerResult('accessibility');
        $lh = LighthouseReport::make($ctx->lighthouse);
        if (! $lh) {
            $r->meta['lighthouse'] = 'unavailable';

            return $r;
        }
        $r->score = $lh->categoryScore('accessibility');
        $max = (int) config('auditor.accessibility.max_examples', 5);

        $groups = [];
        foreach (self::MAP as $auditId => $code) {
            if (! $lh->failed($auditId)) {
                continue;
            }
            $items = $lh->items($auditId);
            $groups[$code] ??= ['count' => 0, 'selectors' => [], 'audits' => [], 'titles' => []];
            $groups[$code]['count'] += max(1, count($items));
            $groups[$code]['selectors'] = array_merge($groups[$code]['selectors'], $lh->selectors($auditId, $max));
            $groups[$code]['audits'][] = $auditId;
            $groups[$code]['titles'][] = $lh->audit($auditId)['title'] ?? $auditId;
        }

        foreach ($groups as $code => $g) {
            $selectors = array_slice(array_values(array_unique($g['selectors'])), 0, $max);
            $r->add($code, sprintf('%d elemento(s) afectado(s). Reglas de Lighthouse/axe: %s.', $g['count'], implode(', ', $g['audits'])), [
                'count' => $g['count'],
                'selectors' => $selectors,
                'lighthouse_audits' => $g['audits'],
            ], 'lighthouse');
        }

        return $r;
    }
}
