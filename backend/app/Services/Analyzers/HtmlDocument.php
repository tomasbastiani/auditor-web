<?php

namespace App\Services\Analyzers;

use DOMDocument;
use DOMElement;
use DOMXPath;

/** Lectura segura del HTML renderizado (sin ejecutar nada). */
class HtmlDocument
{
    public DOMXPath $xpath;

    public function __construct(public string $html)
    {
        $doc = new DOMDocument();
        $prev = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8" ?>'.($html !== '' ? $html : '<html></html>'), LIBXML_NONET | LIBXML_NOWARNING | LIBXML_NOERROR);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        $this->xpath = new DOMXPath($doc);
    }

    /** @return DOMElement[] */
    public function all(string $xpath): array
    {
        $out = [];
        $nodes = $this->xpath->query($xpath);
        if ($nodes) {
            foreach ($nodes as $n) {
                if ($n instanceof DOMElement) {
                    $out[] = $n;
                }
            }
        }

        return $out;
    }

    public function first(string $xpath): ?DOMElement
    {
        return $this->all($xpath)[0] ?? null;
    }

    public function text(string $xpath): ?string
    {
        $n = $this->first($xpath);

        return $n ? trim(preg_replace('/\s+/u', ' ', $n->textContent)) : null;
    }

    public function meta(string $name): ?string
    {
        $lname = strtolower($name);
        foreach ($this->all('//meta') as $m) {
            $key = strtolower($m->getAttribute('name') ?: $m->getAttribute('property'));
            if ($key === $lname) {
                return trim($m->getAttribute('content'));
            }
        }

        return null;
    }

    /** Recorta un fragmento para usar como evidencia (siempre se mostrará como texto). */
    public static function snippet(string $s, int $max = 120): string
    {
        $s = trim(preg_replace('/\s+/u', ' ', $s));

        return mb_strlen($s) > $max ? mb_substr($s, 0, $max - 1).'…' : $s;
    }

    public function outer(DOMElement $el, int $max = 160): string
    {
        return self::snippet($el->ownerDocument->saveHTML($el) ?: '', $max);
    }
}
