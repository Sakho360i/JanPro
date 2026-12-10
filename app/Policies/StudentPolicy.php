<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Student;
use App\Models\User;

/**
 * Règles d'accès aux dossiers élèves. Tout est refusé par défaut :
 * - direction et secrétariat : tous les élèves ;
 * - enseignant : uniquement les élèves de ses classes ;
 * - parent : uniquement ses propres enfants.
 */
class StudentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(Role::Admin, Role::Secretariat, Role::Enseignant);
    }

    public function view(User $user, Student $student): bool
    {
        return match ($user->role) {
            Role::Admin, Role::Secretariat => true,
            Role::Enseignant => $student->classroom_id !== null
                && $user->classrooms()->whereKey($student->classroom_id)->exists(),
            Role::Parent => $student->guardians()->where('guardians.user_id', $user->id)->exists(),
            default => false,
        };
    }

    /** Coordonnées des tuteurs et situation financière : réservées à l'administration. */
    public function viewSensitive(User $user, Student $student): bool
    {
        return $user->isStaff();
    }

    public function create(User $user): bool
    {
        return $user->isStaff();
    }

    public function update(User $user, Student $student): bool
    {
        return $user->isStaff();
    }

    public function delete(User $user, Student $student): bool
    {
        return $user->hasRole(Role::Admin);
    }
}
