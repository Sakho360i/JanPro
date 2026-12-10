<?php

namespace App\Enums;

enum AttendanceStatus: string
{
    case Present = 'present';
    case Absent = 'absent';
    case Retard = 'retard';

    public function label(): string
    {
        return match ($this) {
            self::Present => 'Présent',
            self::Absent => 'Absent',
            self::Retard => 'Retard',
        };
    }

    /** Libellé accordé au genre de l'élève (F / M), comme sur la maquette. */
    public function labelFor(?string $gender): string
    {
        return match ($this) {
            self::Present => $gender === 'F' ? 'Présente' : 'Présent',
            self::Absent => $gender === 'F' ? 'Absente' : 'Absent',
            self::Retard => 'Retard',
        };
    }

    /** Absences et retards : les parents sont prévenus et peuvent justifier. */
    public function needsNotice(): bool
    {
        return $this !== self::Present;
    }
}
