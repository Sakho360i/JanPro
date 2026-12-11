<?php

namespace App\Enums;

/** Origine d'un dossier : formulaire public, guichet du secrétariat ou espace parent. */
enum EnrolmentSource: string
{
    case EnLigne = 'en_ligne';
    case Secretariat = 'secretariat';
    case Parent = 'parent';

    public function label(): string
    {
        return match ($this) {
            self::EnLigne => 'Formulaire en ligne',
            self::Secretariat => 'Secrétariat',
            self::Parent => 'Espace parent',
        };
    }
}
