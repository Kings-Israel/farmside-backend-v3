<?php

namespace App\Support;

use GdImage;
use RuntimeException;

/**
 * Makes the smaller JPEG copies shown on gallery pages. The original file is never changed.
 */
class GalleryImage
{
    public const PREVIEW_EDGE = 2048;

    public const THUMB_EDGE = 800;

    /** Decoding needs about 4 bytes of memory per pixel. */
    private const MAX_PIXELS = 120_000_000;

    /**
     * @return array{preview: string, thumb: string, width: int, height: int}
     */
    public static function make(string $path): array
    {
        $info = @getimagesize($path);

        if (! $info) {
            throw new RuntimeException('This photo could not be read.');
        }

        if ($info[0] * $info[1] > self::MAX_PIXELS) {
            throw new RuntimeException('This photo is too large. The limit is 120 megapixels.');
        }

        self::raiseMemoryLimit();

        $image = match ($info[2]) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($path),
            IMAGETYPE_PNG => @imagecreatefrompng($path),
            IMAGETYPE_WEBP => @imagecreatefromwebp($path),
            IMAGETYPE_GIF => @imagecreatefromgif($path),
            default => false,
        };

        if (! $image) {
            throw new RuntimeException('This photo could not be read.');
        }

        // Scale before rotating, so only the small copy has to be held twice.
        $preview = self::rotate(self::resize($image, self::PREVIEW_EDGE), self::orientation($path, $info[2]));
        unset($image);
        $thumb = self::resize($preview, self::THUMB_EDGE);

        return [
            'preview' => self::jpeg($preview, 85),
            'thumb' => self::jpeg($thumb, 80),
            'width' => imagesx($preview),
            'height' => imagesy($preview),
        ];
    }

    private static function resize(GdImage $source, int $edge): GdImage
    {
        $width = imagesx($source);
        $height = imagesy($source);
        $scale = min(1, $edge / max($width, $height));
        $newWidth = max(1, (int) round($width * $scale));
        $newHeight = max(1, (int) round($height * $scale));

        $canvas = imagecreatetruecolor($newWidth, $newHeight);
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

        return $canvas;
    }

    private static function orientation(string $path, int $type): int
    {
        if ($type !== IMAGETYPE_JPEG || ! function_exists('exif_read_data')) {
            return 1;
        }

        $exif = @exif_read_data($path);

        return (int) ($exif['Orientation'] ?? 1);
    }

    private static function rotate(GdImage $image, int $orientation): GdImage
    {
        if (in_array($orientation, [2, 4, 5, 7], true)) {
            imageflip($image, $orientation === 4 ? IMG_FLIP_VERTICAL : IMG_FLIP_HORIZONTAL);
        }

        // GD rotates counter-clockwise.
        $angle = match ($orientation) {
            3 => 180,
            5, 8 => 90,
            6, 7 => 270,
            default => 0,
        };

        return $angle ? imagerotate($image, $angle, 0) : $image;
    }

    private static function jpeg(GdImage $image, int $quality): string
    {
        imageinterlace($image, true);
        ob_start();
        imagejpeg($image, null, $quality);

        return ob_get_clean();
    }

    private static function raiseMemoryLimit(): void
    {
        $limit = ini_parse_quantity(ini_get('memory_limit'));

        if ($limit !== -1 && $limit < 1024 ** 3) {
            ini_set('memory_limit', '1G');
        }
    }
}
