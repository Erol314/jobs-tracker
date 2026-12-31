<?php

declare(strict_types=1);

namespace App\Support;

use GdImage;
use InvalidArgumentException;

/**
 * Turns an uploaded picture into the two wallpaper files a see-through theme shows: blurred once here, so nothing on
 * the page has to blur it live, and kept inside the wallpaper contract (resources/wallpapers/contract.json): the
 * light file is lifted just enough that no colour channel is below the floor, the dark one dimmed just enough that
 * none is above the ceiling. The picture is shrunk to a few hundred pixels: blurred, it looks the same, and each file
 * is a few KB. The original is not kept.
 */
final class WallpaperImage
{
    /** Width of the blurred picture: a strong blur hides that it is small. */
    private const int SMALL = 160;

    /** Width of the files: big enough that the browser's scaling adds no visible steps. */
    private const int WIDTH = 640;

    /** Kept inside the contract by this much more, as WebP's compression moves a few colours a little. */
    private const float MARGIN = 0.04;

    /**
     * The light and dark files, as WebP bytes.
     *
     * @return array{light: string, dark: string}
     *
     * @throws InvalidArgumentException when the bytes are no picture GD can read
     */
    public static function make(string $bytes, int $orientation = 1): array
    {
        $image = @imagecreatefromstring($bytes);
        if ($image === false) {
            throw new InvalidArgumentException('Not a picture.');
        }
        $small = self::blurred(self::upright($image, $orientation));
        [$low, $high] = self::range($small);
        $contract = self::contract();

        // Lift: c' = lift + (1 - lift) c maps the darkest channel to the floor. Dim: c' = dim c maps the brightest to
        // the ceiling. Both are done on the small picture; the bilinear scaling up only mixes its colours, so it
        // can't leave the bounds.
        $floor = $contract['lightFloor'] + self::MARGIN;
        $lift = $low >= $floor ? 0.0 : ($floor - $low) / (1 - $low);
        $ceiling = $contract['darkCeiling'] - self::MARGIN;
        $dim = $high <= $ceiling ? 1.0 : $ceiling / $high;

        return [
            'light' => self::webp(self::mapped($small, 1 - $lift, $lift)),
            'dark' => self::webp(self::mapped($small, $dim, 0.0)),
        ];
    }

    /**
     * resources/wallpapers/contract.json.
     *
     * @return array{lightFloor: float, darkCeiling: float}
     */
    public static function contract(): array
    {
        $json = json_decode((string) file_get_contents(resource_path('wallpapers/contract.json')), true);
        $json = is_array($json) ? $json : [];

        return [
            'lightFloor' => is_numeric($json['lightFloor'] ?? null) ? (float) $json['lightFloor'] : 1.0,
            'darkCeiling' => is_numeric($json['darkCeiling'] ?? null) ? (float) $json['darkCeiling'] : 0.0,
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

    /** Shrunk to SMALL pixels wide on white, then blurred a few times: a strong blur at the price of a tiny picture. */
    private static function blurred(GdImage $image): GdImage
    {
        $scaled = imagescale($image, self::SMALL, -1, IMG_BILINEAR_FIXED);
        // On white, so see-through parts of a PNG don't count as black.
        $small = $scaled === false ? false : imagecreatetruecolor(imagesx($scaled), imagesy($scaled));
        if ($scaled === false || $small === false) {
            throw new InvalidArgumentException('Cannot scale the picture.');
        }
        imagefill($small, 0, 0, 0xFFFFFF);
        imagecopy($small, $scaled, 0, 0, 0, 0, imagesx($scaled), imagesy($scaled));
        for ($i = 0; $i < 6; $i++) {
            imagefilter($small, IMG_FILTER_GAUSSIAN_BLUR);
        }

        return $small;
    }

    /**
     * The darkest and the brightest colour channel in the picture, from 0 to 1.
     *
     * @return array{float, float}
     */
    private static function range(GdImage $image): array
    {
        [$low, $high] = [255, 0];
        for ($y = 0, $h = imagesy($image); $y < $h; $y++) {
            for ($x = 0, $w = imagesx($image); $x < $w; $x++) {
                $rgb = imagecolorat($image, $x, $y);
                foreach ([($rgb >> 16) & 0xFF, ($rgb >> 8) & 0xFF, $rgb & 0xFF] as $channel) {
                    $low = min($low, $channel);
                    $high = max($high, $channel);
                }
            }
        }

        return [$low / 255, $high / 255];
    }

    /** Every channel through c' = slope c + intercept, then scaled up to WIDTH. */
    private static function mapped(GdImage $small, float $slope, float $intercept): GdImage
    {
        $copy = imagescale($small, imagesx($small), imagesy($small), IMG_NEAREST_NEIGHBOUR);
        if ($copy === false) {
            throw new InvalidArgumentException('Cannot copy the picture.');
        }
        $map = static fn (int $c): int => max(0, min(255, (int) round($slope * $c + $intercept * 255)));
        for ($y = 0, $h = imagesy($copy); $y < $h; $y++) {
            for ($x = 0, $w = imagesx($copy); $x < $w; $x++) {
                $rgb = imagecolorat($copy, $x, $y);
                imagesetpixel($copy, $x, $y, ($map(($rgb >> 16) & 0xFF) << 16) | ($map(($rgb >> 8) & 0xFF) << 8)
                    | $map($rgb & 0xFF));
            }
        }
        $big = imagescale($copy, self::WIDTH, -1, IMG_BILINEAR_FIXED);
        if ($big === false) {
            throw new InvalidArgumentException('Cannot scale the picture.');
        }

        return $big;
    }

    private static function webp(GdImage $image): string
    {
        ob_start();
        imagewebp($image, null, 85);

        return (string) ob_get_clean();
    }
}
