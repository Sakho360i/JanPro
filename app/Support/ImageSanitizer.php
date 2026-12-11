<?php

namespace App\Support;

/**
 * Réécrit une photo (JPEG ou PNG) pixel par pixel : tout ce qui n'est pas l'image
 * disparaît (code caché dans le fichier, métadonnées EXIF dont la position GPS du téléphone).
 * Un fichier qui se dit image mais qu'on ne peut pas décoder est refusé.
 */
class ImageSanitizer
{
    public const MIMES = ['image/jpeg', 'image/png'];

    /** Le fichier est-il une vraie image décodable ? */
    public static function isDecodable(string $path): bool
    {
        $info = @getimagesize($path);
        if (! $info || ! in_array($info['mime'], self::MIMES, true)) {
            return false;
        }

        $image = @imagecreatefromstring((string) file_get_contents($path));
        if ($image === false) {
            return false;
        }
        imagedestroy($image);

        return true;
    }

    /** Réécrit l'image en place. Retourne false si ce n'est pas une image valide. */
    public static function reencode(string $path): bool
    {
        $info = @getimagesize($path);
        $image = $info ? @imagecreatefromstring((string) file_get_contents($path)) : false;
        if ($image === false || ! in_array($info['mime'], self::MIMES, true)) {
            return false;
        }

        $ok = $info['mime'] === 'image/png'
            ? (imagesavealpha($image, true) && imagepng($image, $path, 6))
            : imagejpeg($image, $path, 85);
        imagedestroy($image);
        clearstatcache(true, $path);

        return $ok;
    }
}
