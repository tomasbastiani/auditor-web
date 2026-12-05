<?php

namespace App\Support;

/**
 * Convierte capturas PNG a JPEG más livianos (redimensionadas a un ancho máximo y recortadas en alto).
 * Lo usan la IA (imágenes que se envían) y el PDF (capturas embebidas).
 */
class ImageEncoder
{
    public static function jpeg(string $path, int $maxWidth, int $maxHeight, int $quality): ?string
    {
        if (! is_file($path) || ! function_exists('imagecreatefrompng')) {
            return null;
        }
        $src = @imagecreatefrompng($path);
        if (! $src) {
            return null;
        }
        $w = imagesx($src);
        $h = imagesy($src);
        $scale = min(1, $maxWidth / max(1, $w));
        $newW = max(1, (int) round($w * $scale));
        $newH = max(1, min((int) round($h * $scale), $maxHeight));
        $srcH = min($h, (int) round($newH / $scale));

        $dst = imagecreatetruecolor($newW, $newH);
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $newW, $newH, $w, $srcH);
        ob_start();
        imagejpeg($dst, null, $quality);
        $jpeg = (string) ob_get_clean();
        imagedestroy($src);
        imagedestroy($dst);

        return $jpeg !== '' ? $jpeg : null;
    }
}
