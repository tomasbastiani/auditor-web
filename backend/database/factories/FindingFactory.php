<?php

namespace Database\Factories;

use App\Models\Audit;
use Illuminate\Database\Eloquent\Factories\Factory;

class FindingFactory extends Factory
{
    public function definition()
    {
        return [
            'audit_id' => Audit::factory(),
            'agency_id' => fn (array $attrs) => Audit::withoutGlobalScopes()->find($attrs['audit_id'])->agency_id,
            'dimension' => 'seo',
            'code' => 'seo.missing_meta_description',
            'title' => 'Google no tiene una descripción de tu página para mostrar',
            'business_explanation' => 'Explicación de negocio.',
            'technical_detail' => 'Detalle técnico.',
            'fix_suggestion' => 'Cómo resolverlo.',
            'severity' => 'high',
            'impact' => 4,
            'effort' => 1,
            'hours_min' => 0.5,
            'hours_max' => 1,
            'source' => 'rule',
            'is_suggestion' => false,
            'evidence' => [],
            'status' => 'open',
        ];
    }
}
