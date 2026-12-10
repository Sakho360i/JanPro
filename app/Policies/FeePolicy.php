<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Fee;
use App\Models\User;

class FeePolicy
{
    public function view(User $user, Fee $fee): bool
    {
        if ($user->isStaff()) {
            return true;
        }

        return $user->hasRole(Role::Parent)
            && $fee->student->guardians()->where('guardians.user_id', $user->id)->exists();
    }

    /** Module scolarité (liste, guichet, export, relances groupées) : administration uniquement. */
    public function collect(User $user): bool
    {
        return $user->isStaff();
    }

    /** Relancer une famille ou encaisser : administration uniquement. */
    public function remind(User $user, Fee $fee): bool
    {
        return $user->isStaff();
    }

    public function recordPayment(User $user, Fee $fee): bool
    {
        return $user->isStaff();
    }
}
