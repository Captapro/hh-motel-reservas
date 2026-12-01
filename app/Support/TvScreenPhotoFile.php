<?php

namespace App\Support;

/**
 * Prepara una foto de fondo del TV: la reduce a MAX_SIDE px por lado y la
 * guarda en JPEG (es un fondo oscurecido, no necesita más calidad).
 */
class TvScreenPhotoFile
{
    public const MAX_SIDE = 1920;

    /** @return array{0: string, 1: string}|null contenido y tipo, o null si no es una imagen legible. */
    public static function prepare(string $contents): ?array
    {
        $info = @getimagesizefromstring($contents);
        $image = $info ? @imagecreatefromstring($contents) : false;
        if (! $image) {
            return null;
        }

        [$width, $height] = [imagesx($image), imagesy($image)];
        $scale = min(1, self::MAX_SIDE / max($width, $height));
        $w = max(1, (int) round($width * $scale));
        $h = max(1, (int) round($height * $scale));
        $out = imagecreatetruecolor($w, $h);
        // Fondo negro por si la imagen trae transparencia (PNG).
        imagefill($out, 0, 0, imagecolorallocate($out, 0, 0, 0));
        imagecopyresampled($out, $image, 0, 0, 0, 0, $w, $h, $width, $height);

        ob_start();
        imagejpeg($out, null, 82);

        return [(string) ob_get_clean(), 'image/jpeg'];
    }
}
