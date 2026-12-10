<?php

namespace App\Support;

/** Affichage des notes à la française : 14,5 ; 7,25 ; 12. */
class Note
{
    public static function format(?float $value, int $decimals = 2): string
    {
        if ($value === null) {
            return '—';
        }
        $s = number_format($value, $decimals, ',', '');

        return str_contains($s, ',') ? rtrim(rtrim($s, '0'), ',') : $s;
    }

    /** Lit une note saisie (« 14,5 », « 14.5 », « abs »). null = vide. */
    public static function parse(?string $input): array
    {
        $input = trim((string) $input);
        if ($input === '' || $input === '—' || $input === '-') {
            return ['empty' => true];
        }
        if (in_array(mb_strtolower($input), ['abs', 'absent', 'a'], true)) {
            return ['absent' => true];
        }
        $normalized = str_replace([',', ' '], ['.', ''], $input);
        if (! preg_match('/^\d{1,2}(\.\d{1,2})?$/', $normalized)) {
            return ['invalid' => true];
        }

        return ['score' => (float) $normalized];
    }
}
