<?php

namespace App\Enums;

enum EvaluationKind: string
{
    case Devoir = 'devoir';
    case Composition = 'composition';

    public function label(): string
    {
        return match ($this) {
            self::Devoir => 'Devoir',
            self::Composition => 'Composition',
        };
    }
}
