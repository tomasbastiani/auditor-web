<?php

namespace App\Models\Concerns;

use App\Models\Agency;
use App\Support\CurrentAgency;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Global scope multi-agencia: filtra por la agencia del usuario logueado
 * y completa agency_id al crear.
 */
trait BelongsToAgency
{
    public static function bootBelongsToAgency(): void
    {
        static::addGlobalScope('agency', function (Builder $builder) {
            if ($id = CurrentAgency::id()) {
                $builder->where($builder->getModel()->getTable().'.agency_id', $id);
            }
        });

        static::creating(function ($model) {
            if (empty($model->agency_id) && ($id = CurrentAgency::id())) {
                $model->agency_id = $id;
            }
        });
    }

    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }
}
