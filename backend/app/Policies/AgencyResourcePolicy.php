<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Política base: owner y member operan sobre recursos de su propia agencia.
 * (El global scope ya filtra; esto es defensa en profundidad.)
 */
abstract class AgencyResourcePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active;
    }

    public function create(User $user): bool
    {
        return $user->is_active;
    }

    public function view(User $user, Model $model): bool
    {
        return $this->sameAgency($user, $model);
    }

    public function update(User $user, Model $model): bool
    {
        return $this->sameAgency($user, $model);
    }

    public function delete(User $user, Model $model): bool
    {
        return $this->sameAgency($user, $model);
    }

    protected function sameAgency(User $user, Model $model): bool
    {
        return $user->is_active && (int) $model->agency_id === (int) $user->agency_id;
    }
}
