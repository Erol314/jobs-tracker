<?php

declare(strict_types=1);

namespace App\Support;

use GdImage;
use InvalidArgumentException;

/**
 * Turns an uploaded picture into the two files a see-through theme shows: the picture itself, sharp, at most SHARP
 * pixels on its longest side, and a small blurred copy for panels that look frosted, blurred once here so nothing on
 * the page has to blur it live. Colours are kept as they are: the themes' see-through colours are strong enough for
 * text over any picture (themeContrast.test.ts checks them over black and over white). The original is not kept.
 */
final class WallpaperImage
{
    /** Longest side of the sharp file: sharp on a 1440p screen, a few hundred KB as WebP. */
    private const int SHARP = 2560;

    /** Width of the picture that is blurred: a strong blur hides that it is small. */
    private const int SMALL = 160;

    /** Width of the blurred file: big enough that the browser's scaling adds no visible steps. */
    private const int WIDTH = 640;

    /**
     * The sharp and the blurred file, as WebP bytes.
     *
     * @return array{sharp: string, frost: string}
     *
     * @throws InvalidArgumentException when the bytes are no picture GD can read
     */
    public static function make(string $bytes, int $orientation = 1): array
    {
        $image = @imagecreatefromstring($bytes);
        if ($image === false) {
            throw new InvalidArgumentException('Not a picture.');
        }
        $image = self::upright($image, $orientation);
        $scale = min(1.0, self::SHARP / max(imagesx($image), imagesy($image)));

        return [
            'sharp' => self::webp(self::flat($image, (int) round(imagesx($image) * $scale)), 82),
            'frost' => self::webp(self::scaled(self::blurred($image), self::WIDTH), 85),
        ];
    }

    /** A phone photo stores "turn me" in EXIF instead of turning its pixels. */
    private static function upright(GdImage $image, int $orientation): GdImage
    {
        $angle = match ($orientation) {
            3 => 180,
            6 => 270,
            8 => 90,
            default => 0,
        };
        $turned = $angle === 0 ? false : imagerotate($image, $angle, 0);

        return $turned === false ? $image : $turned;
    }

    /** The picture at the given width, on white, so see-through parts of a PNG don't turn black. */
    private static function flat(GdImage $image, int $width): GdImage
    {
        $scaled = imagescale($image, max(1, $width), -1, IMG_BILINEAR_FIXED);
        $flat = $scaled === false ? false : imagecreatetruecolor(imagesx($scaled), imagesy($scaled));
        if ($scaled === false || $flat === false) {
            throw new InvalidArgumentException('Cannot scale the picture.');
        }
        imagefill($flat, 0, 0, 0xFFFFFF);
        imagecopy($flat, $scaled, 0, 0, 0, 0, imagesx($scaled), imagesy($scaled));

        return $flat;
    }

    /** Shrunk to SMALL pixels wide, then blurred a few times: a strong blur at the price of a tiny picture. */
    private static function blurred(GdImage $image): GdImage
    {
        $small = self::flat($image, self::SMALL);
        for ($i = 0; $i < 6; $i++) {
            imagefilter($small, IMG_FILTER_GAUSSIAN_BLUR);
        }

        return $small;
    }

    private static function scaled(GdImage $image, int $width): GdImage
    {
        $big = imagescale($image, $width, -1, IMG_BILINEAR_FIXED);
        if ($big === false) {
            throw new InvalidArgumentException('Cannot scale the picture.');
        }

        return $big;
    }

    private static function webp(GdImage $image, int $quality): string
    {
        ob_start();
        imagewebp($image, null, $quality);

        return (string) ob_get_clean();
    }
}
