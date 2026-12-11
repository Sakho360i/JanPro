<?php

namespace App\Enums;

enum HomeworkKind: string
{
    case Exercices = 'exercices';
    case Lecon = 'lecon';
    case Controle = 'controle';

    public function label(): string
    {
        return match ($this) {
            self::Exercices => 'Exercices',
            self::Lecon => 'Leçon à apprendre',
            self::Controle => 'Contrôle prévu',
        };
    }
}
