<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\ClassroomSubject;
use App\Models\Evaluation;
use App\Models\User;

/**
 * Saisie des notes. Refus par défaut :
 * - seul l'enseignant affecté à la matière dans la classe crée et saisit ;
 * - direction et secrétariat consultent ;
 * - plus aucune modification une fois les résultats du trimestre validés ;
 * - parents : jamais (ils passent par les vues parent, filtrées sur leurs enfants).
 */
class EvaluationPolicy
{
    public function view(User $user, Evaluation $evaluation): bool
    {
        return $user->isStaff() || $this->teaches($user, $evaluation);
    }

    public function update(User $user, Evaluation $evaluation): bool
    {
        return $this->teaches($user, $evaluation) && ! $evaluation->isLocked();
    }

    public function delete(User $user, Evaluation $evaluation): bool
    {
        return $this->update($user, $evaluation);
    }

    /** Création d'une évaluation pour une matière d'une classe. */
    public static function canEnterGrades(User $user, ClassroomSubject $assignment): bool
    {
        return $user->hasRole(Role::Enseignant) && $assignment->teacher_id === $user->id;
    }

    private function teaches(User $user, Evaluation $evaluation): bool
    {
        $assignment = $evaluation->assignment();

        return $assignment !== null && self::canEnterGrades($user, $assignment);
    }
}
