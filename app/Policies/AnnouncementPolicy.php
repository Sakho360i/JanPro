<?php

namespace App\Policies;

use App\Models\Announcement;
use App\Models\User;

/** Annonces : rédigées par la direction et le secrétariat, lues par les familles visées. */
class AnnouncementPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isStaff();
    }

    public function create(User $user): bool
    {
        return $user->isStaff();
    }

    public function view(User $user, Announcement $announcement): bool
    {
        if ($user->isStaff()) {
            return true;
        }

        return $announcement->recipients()
            ->whereHas('guardian', fn ($g) => $g->where('user_id', $user->id))
            ->exists();
    }
}
