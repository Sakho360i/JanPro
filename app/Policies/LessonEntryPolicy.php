<?php

namespace App\Policies;

use App\Models\LessonEntry;
use App\Models\User;

/**
 * Cahier de textes. Refus par défaut :
 * - seul l'enseignant affecté à la matière dans la classe écrit, modifie, supprime ;
 * - plus aucune modification une fois la semaine visée par la direction ;
 * - direction et secrétariat consultent ; parents : vue filtrée sur leurs enfants.
 */
class LessonEntryPolicy
{
    public function view(User $user, LessonEntry $entry): bool
    {
        return $user->isStaff() || $this->teaches($user, $entry);
    }

    public function update(User $user, LessonEntry $entry): bool
    {
        return $this->teaches($user, $entry) && ! $entry->isLocked();
    }

    public function delete(User $user, LessonEntry $entry): bool
    {
        return $this->update($user, $entry);
    }

    private function teaches(User $user, LessonEntry $entry): bool
    {
        return $entry->assignment !== null && EvaluationPolicy::canEnterGrades($user, $entry->assignment);
    }
}
