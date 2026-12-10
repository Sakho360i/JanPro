<?php

namespace App\Policies;

use App\Models\EnrolmentApplication;
use App\Models\User;

/**
 * Dossiers d'inscription : direction et secrétariat uniquement (pièces d'état
 * civil, coordonnées des familles). Les enseignants et les parents n'y ont pas
 * accès ; un parent demande la réinscription de ses enfants depuis son espace.
 */
class EnrolmentApplicationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isStaff();
    }

    public function view(User $user, EnrolmentApplication $application): bool
    {
        return $user->isStaff();
    }

    public function create(User $user): bool
    {
        return $user->isStaff();
    }

    public function decide(User $user, EnrolmentApplication $application): bool
    {
        return $user->isStaff() && $application->isPending();
    }
}
