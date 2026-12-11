<?php

namespace App\Support;

/**
 * Longueur d'un SMS. Un SMS fait 160 caractères de l'alphabet GSM (les accents
 * é è ù à passent), mais un seul caractère hors alphabet (ç, ê, â, î, ô, û, emoji…)
 * fait passer le message en Unicode : 70 caractères seulement. Au-delà, le
 * message est découpé (153 ou 67 caractères par morceau) et chaque morceau est facturé.
 */
class SmsText
{
    private const GSM_BASIC = "@£\$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !\"#¤%&'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà";

    private const GSM_EXTENDED = "^{}\\[~]|€\f";

    /** Remplacements sûrs pour rester dans l'alphabet GSM (ç → c, ê → e…). */
    private const SIMPLIFY = [
        'ç' => 'c', 'ê' => 'e', 'ë' => 'e', 'â' => 'a', 'î' => 'i', 'ï' => 'i', 'ô' => 'o', 'û' => 'u',
        'È' => 'E', 'Ê' => 'E', 'À' => 'A', 'Â' => 'A', 'Î' => 'I', 'Ô' => 'O', 'Û' => 'U',
        '’' => "'", '‘' => "'", '“' => '"', '”' => '"', '«' => '"', '»' => '"', '–' => '-', '—' => '-', '…' => '...',
        "\u{00A0}" => ' ', "\u{202F}" => ' ',
    ];

    public static function isGsm(string $text): bool
    {
        foreach (mb_str_split($text) as $char) {
            if (! str_contains(self::GSM_BASIC, $char) && ! str_contains(self::GSM_EXTENDED, $char)) {
                return false;
            }
        }

        return true;
    }

    /** Nombre de « caractères SMS » (les caractères étendus GSM comptent double). */
    public static function length(string $text): int
    {
        if (! self::isGsm($text)) {
            return mb_strlen($text);
        }
        $n = 0;
        foreach (mb_str_split($text) as $char) {
            $n += str_contains(self::GSM_EXTENDED, $char) ? 2 : 1;
        }

        return $n;
    }

    public static function segments(string $text): int
    {
        $length = self::length($text);
        if ($length === 0) {
            return 0;
        }
        [$single, $multi] = self::isGsm($text) ? [160, 153] : [70, 67];

        return $length <= $single ? 1 : (int) ceil($length / $multi);
    }

    /** Version GSM du texte : évite qu'un « ç » divise par deux la place disponible. */
    public static function simplify(string $text): string
    {
        $text = strtr($text, self::SIMPLIFY);
        $text = preg_replace('/[ \t]+/u', ' ', $text);

        return trim(preg_replace("/\n{3,}/", "\n\n", $text));
    }

    /** Coupe proprement pour tenir dans $max caractères (sur un mot, avec « … » remplacé par « ... »). */
    public static function fit(string $text, int $max = 160): string
    {
        $text = self::simplify($text);
        if (self::length($text) <= $max) {
            return $text;
        }
        $cut = mb_substr($text, 0, $max - 3);
        $space = mb_strrpos($cut, ' ');
        if ($space !== false && $space > $max / 2) {
            $cut = mb_substr($cut, 0, $space);
        }

        return rtrim($cut, ' ,;:.').'...';
    }
}
