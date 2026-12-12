<?php

namespace App\Enums;

/** Pointage d'un élève dans le bus. */
enum BoardingStatus: string
{
    case Monte = 'monte';
    case Absent = 'absent';

    public function labelFor(?string $gender): string
    {
        $f = $gender === 'F';

        return match ($this) {
            self::Monte => $f ? 'Montée' : 'Monté',
            self::Absent => $f ? 'Absente' : 'Absent',
        };
    }
}
