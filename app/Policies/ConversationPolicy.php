<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Conversation;
use App\Models\User;

/**
 * Accès aux fils de discussion (refus par défaut, voir Conversation::scopeVisibleTo) :
 * - parent : ses fils, pour un enfant qui lui est rattaché ;
 * - enseignant : ses fils, pour un élève de ses classes ;
 * - secrétariat : les fils adressés à la direction ;
 * - direction : tous les fils, mais en lecture seule pour ceux d'un enseignant.
 */
class ConversationPolicy
{
    public function view(User $user, Conversation $conversation): bool
    {
        return Conversation::query()->visibleTo($user)->whereKey($conversation->id)->exists();
    }

    public function reply(User $user, Conversation $conversation): bool
    {
        if (! $this->view($user, $conversation)) {
            return false;
        }

        return match ($user->role) {
            Role::Admin => $conversation->teacher_id === null,
            default => true,
        };
    }
}
