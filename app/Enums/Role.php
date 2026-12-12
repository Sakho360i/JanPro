<?php

namespace App\Enums;

enum Role: string
{
    case Admin = 'admin';
    case Secretariat = 'secretariat';
    case Enseignant = 'enseignant';
    case Parent = 'parent';
    case Accompagnateur = 'accompagnateur';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Direction',
            self::Secretariat => 'Secrétariat',
            self::Enseignant => 'Enseignant',
            self::Parent => 'Parent',
            self::Accompagnateur => 'Accompagnateur bus',
        };
    }

    /** Rôles qui gèrent l'école (dossiers élèves, scolarité). */
    public function isStaff(): bool
    {
        return in_array($this, [self::Admin, self::Secretariat], true);
    }

    /** Page d'accueil propre à chaque rôle après connexion. */
    public function homeRoute(): string
    {
        return match ($this) {
            self::Admin, self::Secretariat => 'admin.dashboard',
            self::Enseignant => 'enseignant.accueil',
            self::Parent => 'parent.accueil',
            self::Accompagnateur => 'transport.accueil',
        };
    }
}
