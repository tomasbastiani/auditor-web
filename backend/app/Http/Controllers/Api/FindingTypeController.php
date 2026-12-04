<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\FindingType;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Catálogo de tipos de hallazgo de la agencia (solo owner).
 * Los cambios se aplican a las auditorías nuevas; las existentes conservan sus valores.
 */
class FindingTypeController extends Controller
{
    public function index(Request $request)
    {
        $this->authorize('viewAny', FindingType::class);
        $q = FindingType::query()->orderBy('dimension')->orderBy('code');
        if ($d = $request->query('dimension')) {
            $q->where('dimension', $d);
        }

        return response()->json(['data' => $q->get()->map(fn (FindingType $t) => self::present($t))]);
    }

    public function update(Request $request, FindingType $findingType)
    {
        $this->authorize('update', $findingType);
        $data = $request->validate([
            'default_title' => ['sometimes', 'required', 'string', 'max:255'],
            'default_business_explanation' => ['sometimes', 'required', 'string', 'max:5000'],
            'default_fix' => ['sometimes', 'required', 'string', 'max:5000'],
            'impact' => ['sometimes', 'required', 'integer', 'between:1,5'],
            'effort' => ['sometimes', 'required', 'integer', 'between:1,5'],
            'hours_min' => ['sometimes', 'required', 'numeric', 'min:0', 'max:999'],
            'hours_max' => ['sometimes', 'required', 'numeric', 'min:0', 'max:999'],
            'is_active' => ['sometimes', 'boolean'],
        ], [], [
            'default_title' => 'título', 'default_business_explanation' => 'explicación', 'default_fix' => 'cómo resolverlo',
            'impact' => 'impacto', 'effort' => 'dificultad', 'hours_min' => 'horas mínimas', 'hours_max' => 'horas máximas',
        ]);

        $min = (float) ($data['hours_min'] ?? $findingType->hours_min);
        $max = (float) ($data['hours_max'] ?? $findingType->hours_max);
        if ($max < $min) {
            throw ValidationException::withMessages(['hours_max' => 'Las horas máximas no pueden ser menos que las mínimas.']);
        }

        $findingType->fill($data)->save();

        return response()->json(self::present($findingType));
    }

    public static function present(FindingType $t): array
    {
        return $t->only([
            'id', 'code', 'dimension', 'default_title', 'default_business_explanation', 'default_fix',
            'impact', 'effort', 'hours_min', 'hours_max', 'is_active',
        ]);
    }
}
