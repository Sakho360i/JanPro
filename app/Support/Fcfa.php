<?php

namespace App\Support;

/** Mise en forme des montants en francs CFA (entiers, pas de centimes). */
class Fcfa
{
    /** 50000 → "50 000" (espace insécable fine). */
    public static function format(int $amount): string
    {
        return number_format($amount, 0, ',', "\u{202F}");
    }

    /** 11400000 → "11,4 M" ; 2100000 → "2,1 M". */
    public static function short(int $amount): string
    {
        if ($amount >= 1_000_000) {
            $m = round($amount / 1_000_000, $amount >= 10_000_000 ? 1 : 2);
            $txt = rtrim(rtrim(number_format($m, 2, ',', ''), '0'), ',');

            return $txt."\u{00A0}M";
        }

        return self::format($amount);
    }
}
