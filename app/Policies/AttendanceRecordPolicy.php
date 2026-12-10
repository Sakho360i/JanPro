<?php

namespace App\Policies;

use App\Enums\JustificationStatus;
use App\Enums\Role;
use App\Models\AttendanceRecord;
use App\Models\User;

/**
 * Justification des absences et retards :
 * - un parent justifie uniquement les absences ou retards de ses propres enfants,
 *   tant que la direction ne l'a pas acceptée ;
 * - la direction et le secrétariat examinent les justificatifs.
 * Les enseignants ne voient pas les motifs (données de santé possibles).
 */
class AttendanceRecordPolicy
{
    public function justify(User $user, AttendanceRecord $record): bool
    {
        if (! $user->hasRole(Role::Parent) || ! $record->status->needsNotice()) {
            return false;
        }

        if ($record->justification?->status === JustificationStatus::Acceptee) {
            return false;
        }

        return $record->student()->whereHas('guardians', fn ($q) => $q->where('guardians.user_id', $user->id))->exists();
    }

    public function review(User $user, AttendanceRecord $record): bool
    {
        return $user->isStaff() && $record->justification !== null;
    }
}
