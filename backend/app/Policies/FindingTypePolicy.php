<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Solo el owner edita el catálogo de hallazgos. */
class FindingTypePolicy extends AgencyResourcePolicy
{
    public function update(User $user, Model $model): bool
    {
        return $user->isOwner() && $this->sameAgency($user, $model);
    }
}
