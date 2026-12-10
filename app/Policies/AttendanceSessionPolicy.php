<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Classroom;
use App\Models\User;

/**
 * Appel : seul un enseignant affecté à la classe fait l'appel.
 * Le suivi des absences de l'école est réservé à la direction et au secrétariat.
 */
class AttendanceSessionPolicy
{
    public function take(User $user, Classroom $classroom): bool
    {
        return $user->hasRole(Role::Enseignant)
            && $user->classrooms()->whereKey($classroom->id)->exists();
    }

    public function viewAny(User $user): bool
    {
        return $user->isStaff();
    }
}
