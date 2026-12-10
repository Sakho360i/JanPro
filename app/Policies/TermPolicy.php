<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Student;
use App\Models\Term;
use App\Models\User;

/**
 * Résultats trimestriels et bulletins :
 * - direction et secrétariat consultent les résultats et génèrent les bulletins ;
 * - seule la direction valide (ou rouvre) les résultats d'une classe ;
 * - un parent ne télécharge que le bulletin de ses enfants, et seulement validé ;
 * - un enseignant n'a pas accès aux bulletins.
 */
class TermPolicy
{
    public function viewResults(User $user, Term $term): bool
    {
        return $user->isStaff();
    }

    public function validateResults(User $user, Term $term): bool
    {
        return $user->hasRole(Role::Admin);
    }

    public function downloadReportCard(User $user, Term $term, Student $student): bool
    {
        if ($user->isStaff()) {
            return true;
        }

        return $user->hasRole(Role::Parent)
            && $student->classroom_id !== null
            && $student->guardians()->where('guardians.user_id', $user->id)->exists()
            && $term->isValidatedFor($student->classroom_id);
    }
}
