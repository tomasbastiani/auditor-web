<?php

namespace App\Services\Analyzers;

use App\Models\Site;
use App\Services\Audit\AuditContext;

/**
 * SEO: chequeos propios sobre el HTML renderizado + robots/sitemap, combinados con Lighthouse SEO.
 */
class SeoAnalyzer implements Analyzer
{
    public function analyze(AuditContext $ctx): AnalyzerResult
    {
        $r = new AnalyzerResult('seo');
        $cfg = config('auditor.seo');
        $doc = new HtmlDocument($ctx->html);

        // <title>
        $title = $doc->text('//head/title') ?? $doc->text('//title');
        if ($title === null || $title === '') {
            $r->add('seo.missing_title', 'La página no tiene etiqueta <title>.', ['title' => null]);
        } else {
            $len = mb_strlen($title);
            if ($len < $cfg['title_min'] || $len > $cfg['title_max']) {
                $r->add('seo.title_length', sprintf('El título tiene %d caracteres (recomendado: %d a %d).', $len, $cfg['title_min'], $cfg['title_max']),
                    ['title' => HtmlDocument::snippet($title, 200), 'length' => $len]);
            }
        }

        // Meta description
        $desc = $doc->meta('description');
        if ($desc === null || $desc === '') {
            $r->add('seo.missing_meta_description', 'No hay <meta name="description">.', ['description' => null]);
        } else {
            $len = mb_strlen($desc);
            if ($len < $cfg['description_min'] || $len > $cfg['description_max']) {
                $r->add('seo.meta_description_length', sprintf('La descripción tiene %d caracteres (recomendado: %d a %d).', $len, $cfg['description_min'], $cfg['description_max']),
                    ['description' => HtmlDocument::snippet($desc, 200), 'length' => $len]);
            }
        }

        // Encabezados
        $h1s = $doc->all('//h1');
        if (count($h1s) !== 1) {
            $r->add('seo.h1_count', sprintf('Se encontraron %d etiquetas <h1> (debería haber exactamente 1).', count($h1s)),
                ['h1_count' => count($h1s), 'examples' => array_map(fn ($h) => HtmlDocument::snippet($h->textContent, 80), array_slice($h1s, 0, 3))]);
        }
        $skips = $this->headingSkips($doc);
        if ($skips) {
            $r->add('seo.heading_hierarchy', 'La jerarquía de encabezados saltea niveles: '.implode(', ', array_slice($skips, 0, 5)).'.', ['skips' => array_slice($skips, 0, 5)]);
        }

        // Imágenes sin alt
        $imgs = $doc->all('//img');
        $noAlt = array_values(array_filter($imgs, fn ($i) => ! $i->hasAttribute('alt')));
        if (count($noAlt) > 0) {
            $r->add('seo.images_missing_alt', sprintf('%d de %d imágenes no tienen atributo alt.', count($noAlt), count($imgs)), [
                'count' => count($noAlt),
                'total' => count($imgs),
                'examples' => array_map(fn ($i) => HtmlDocument::snippet($i->getAttribute('src') ?: $doc->outer($i), 120), array_slice($noAlt, 0, 5)),
            ]);
        }

        // Canonical
        $canonical = null;
        foreach ($doc->all('//link[@rel]') as $l) {
            if (in_array('canonical', preg_split('/\s+/', strtolower($l->getAttribute('rel'))), true)) {
                $canonical = trim($l->getAttribute('href'));
                break;
            }
        }
        if (! $canonical) {
            $r->add('seo.missing_canonical', 'No hay <link rel="canonical">.', ['canonical' => null]);
        } else {
            $cHost = parse_url($canonical, PHP_URL_HOST);
            if ($cHost && Site::normalizeDomain($cHost) !== Site::normalizeDomain($ctx->host())) {
                $r->add('seo.canonical_other_domain', 'La URL canónica apunta a otro dominio: '.HtmlDocument::snippet($canonical, 160), ['canonical' => HtmlDocument::snippet($canonical, 200)]);
            }
        }

        // robots.txt y sitemap
        $robots = $ctx->domain['robots'] ?? null;
        if ($robots !== null) {
            if (empty($robots['exists'])) {
                $r->add('seo.missing_robots_txt', 'No se encontró /robots.txt.', ['status' => $robots['status'] ?? null]);
            } elseif (! empty($robots['blocks_all'])) {
                $r->add('seo.robots_blocks_all', 'El robots.txt contiene "Disallow: /" para todos los agentes.', [], 'rule', 'critical');
            }
        }
        $sitemap = $ctx->domain['sitemap'] ?? null;
        if ($sitemap !== null && empty($sitemap['exists'])) {
            $r->add('seo.missing_sitemap', 'No se encontró sitemap.xml (ni en /sitemap.xml ni declarado en robots.txt).', ['declared_in_robots' => $robots['sitemaps'] ?? []]);
        }

        // lang
        $html = $doc->first('//html');
        if (! $html || trim($html->getAttribute('lang')) === '') {
            $r->add('seo.missing_lang', 'La etiqueta <html> no tiene atributo lang.');
        }

        // Open Graph y Twitter
        $og = array_filter(['og:title', 'og:description', 'og:image'], fn ($p) => ! $doc->meta($p));
        if ($og) {
            $r->add('seo.missing_open_graph', 'Faltan etiquetas Open Graph: '.implode(', ', $og).'.', ['missing' => array_values($og)]);
        }
        if (! $doc->meta('twitter:card')) {
            $r->add('seo.missing_twitter_card', 'No hay <meta name="twitter:card">.');
        }

        // Datos estructurados
        if (count($doc->all('//script[@type="application/ld+json"]')) === 0 && count($doc->all('//*[@itemscope]')) === 0) {
            $r->add('seo.missing_structured_data', 'No se encontraron datos estructurados (JSON-LD ni microdatos).');
        }

        // noindex
        $robotsMeta = strtolower((string) $doc->meta('robots').' '.(string) $doc->meta('googlebot'));
        $xRobots = strtolower((string) $ctx->header('x-robots-tag'));
        if (str_contains($robotsMeta, 'noindex') || str_contains($xRobots, 'noindex')) {
            $r->add('seo.noindex', 'La página tiene la directiva noindex ('.(str_contains($xRobots, 'noindex') ? 'header X-Robots-Tag' : 'meta robots').').', [], 'rule', 'critical');
        }

        // Puntaje
        $own = 100;
        foreach ($r->codes() as $code) {
            $own -= (int) ($cfg['penalties'][$code] ?? 0);
        }
        $own = max(0, $own);
        $lh = LighthouseReport::make($ctx->lighthouse)?->categoryScore('seo');
        $r->meta['own_score'] = $own;
        $r->meta['lighthouse_score'] = $lh;
        if ($lh === null) {
            $r->score = $own;
        } else {
            $wl = (float) $cfg['lighthouse_weight'];
            $wo = (float) $cfg['own_checks_weight'];
            $r->score = (int) round(($lh * $wl + $own * $wo) / max(1, $wl + $wo));
        }
        $r->meta['title'] = $title;
        $r->meta['description'] = $desc;

        return $r;
    }

    private function headingSkips(HtmlDocument $doc): array
    {
        $skips = [];
        $prev = 0;
        foreach ($doc->all('//h1|//h2|//h3|//h4|//h5|//h6') as $h) {
            $level = (int) substr($h->tagName, 1);
            if ($prev > 0 && $level > $prev + 1) {
                $skips[] = 'h'.$prev.' → h'.$level;
            } elseif ($prev === 0 && $level > 2) {
                $skips[] = 'inicio → h'.$level;
            }
            $prev = $level;
        }

        return array_values(array_unique($skips));
    }
}
