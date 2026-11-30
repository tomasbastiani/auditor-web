<?php

namespace App\Services\Findings;

use App\Models\Audit;
use App\Models\FindingType;
use App\Services\AgencyProvisioner;

/**
 * Convierte borradores de los analizadores en hallazgos usando el catálogo de la agencia
 * (títulos, explicaciones, impacto, esfuerzo y horas). Los tipos desactivados se omiten.
 */
class FindingBuilder
{
    /** @var array<string, FindingType|null> */
    private array $types = [];

    private ?int $agencyId = null;

    public function forAgency(int $agencyId): static
    {
        if ($this->agencyId !== $agencyId) {
            $this->agencyId = $agencyId;
            $this->types = FindingType::withoutGlobalScopes()->where('agency_id', $agencyId)->get()->keyBy('code')->all();
        }

        return $this;
    }

    public function type(string $code): ?FindingType
    {
        return $this->types[$code] ?? null;
    }

    /** @return array|null atributos para Finding::create, o null si el tipo está desactivado */
    public function build(Audit $audit, string $dimension, array $draft): ?array
    {
        $this->forAgency($audit->agency_id);
        $code = $draft['code'];
        $type = $this->types[$code] ?? null;

        if ($type && ! $type->is_active) {
            return null;
        }
        if ($type) {
            $base = [
                'finding_type_id' => $type->id,
                'dimension' => $type->dimension,
                'title' => $type->default_title,
                'business_explanation' => $type->default_business_explanation,
                'fix_suggestion' => $type->default_fix,
                'impact' => $type->impact,
                'effort' => $type->effort,
                'hours_min' => $type->hours_min,
                'hours_max' => $type->hours_max,
            ];
        } else {
            // Respaldo: catálogo por defecto (por si la agencia todavía no tiene la copia)
            $row = AgencyProvisioner::defaultCatalog()[$code] ?? null;
            if (! $row) {
                return null;
            }
            $base = [
                'finding_type_id' => null,
                'dimension' => $row['dimension'],
                'title' => $row['title'],
                'business_explanation' => $row['explanation'],
                'fix_suggestion' => $row['fix'],
                'impact' => $row['impact'],
                'effort' => $row['effort'],
                'hours_min' => $row['hours'][0],
                'hours_max' => $row['hours'][1],
            ];
        }

        $severity = $draft['severity'] ?? null;
        if (! in_array($severity, ['critical', 'high', 'medium', 'low'], true)) {
            $severity = self::severityForImpact((int) $base['impact']);
        }

        return $base + [
            'agency_id' => $audit->agency_id,
            'audit_id' => $audit->id,
            'code' => $code,
            'technical_detail' => $draft['technical_detail'] ?? null,
            'evidence' => $draft['evidence'] ?? [],
            'severity' => $severity,
            'source' => $draft['source'] ?? 'rule',
            'is_suggestion' => false,
            'status' => 'open',
        ];
    }

    public static function severityForImpact(int $impact): string
    {
        $map = config('auditor.impact_severity');

        return $map[max(1, min(5, $impact))] ?? 'medium';
    }
}
