<?php

namespace App\Support;

/** Numéros sénégalais : 9 chiffres (77, 78, 76, 75, 70, 33…), stockés « 77 123 45 67 ». */
class Phone
{
    public static function normalize(?string $raw): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $raw);
        $digits = preg_replace('/^(00221|221)(?=\d{9}$)/', '', $digits);

        if (! preg_match('/^(7[05678]|3[03])\d{7}$/', $digits)) {
            return null;
        }

        return sprintf('%s %s %s %s', substr($digits, 0, 2), substr($digits, 2, 3), substr($digits, 5, 2), substr($digits, 7, 2));
    }
}
