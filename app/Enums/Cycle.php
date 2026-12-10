<?php

namespace App\Enums;

enum Cycle: string
{
    case Elementaire = 'elementaire';
    case College = 'college';
    case Lycee = 'lycee';

    /** Barème des notes : /10 à l'élémentaire, /20 ensuite. */
    public function gradingScale(): int
    {
        return $this === self::Elementaire ? 10 : 20;
    }
}
