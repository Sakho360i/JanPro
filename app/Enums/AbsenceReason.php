<?php

namespace App\Enums;

enum AbsenceReason: string
{
    case Maladie = 'maladie';
    case RendezVousMedical = 'rendez_vous_medical';
    case Famille = 'evenement_familial';
    case Transport = 'transport';
    case Autre = 'autre';

    public function label(): string
    {
        return match ($this) {
            self::Maladie => 'Maladie',
            self::RendezVousMedical => 'Rendez-vous médical',
            self::Famille => 'Événement familial',
            self::Transport => 'Problème de transport',
            self::Autre => 'Autre motif',
        };
    }
}
