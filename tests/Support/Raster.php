<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Support;

use GdImage;
use RuntimeException;

/**
 * Measures a rasterized page the way a reviewer looks at a print: a small, reviewable image of the
 * whole page to compare against the approved one, how far two images differ, how sharp a region is,
 * and where the ink actually sits inside a region.
 *
 * This is test support, not part of the package: Reporter writes documents and never reads pixels.
 */
final class Raster
{
    /** How much a page is reduced for the committed snapshot: 300 dpi divided by this. */
    public const SNAPSHOT_DIVISOR = 8;

    /**
     * Rasterizes one page of a document at the given resolution and returns the path of the PNG.
     */
    public static function rasterize(string $path, int $page, int $dpi, string $directory): string
    {
        $prefix = sprintf('%s/%s-page%d-%ddpi', $directory, basename($path, '.pdf'), $page, $dpi);
        $command = sprintf(
            'pdftoppm -png -r %d -f %d -l %d -singlefile %s %s 2>/dev/null',
            $dpi,
            $page,
            $page,
            escapeshellarg($path),
            escapeshellarg($prefix),
        );
        $output = [];
        $status = 0;
        exec($command, $output, $status);
        $file = $prefix . '.png';

        if ($status !== 0 || !is_file($file)) {
            throw new RuntimeException('pdftoppm wrote no image for page ' . $page . ' of ' . $path);
        }

        return $file;
    }

    public static function load(string $path): GdImage
    {
        $image = imagecreatefrompng($path);

        if (!$image instanceof GdImage) {
            throw new RuntimeException('Could not read the image ' . $path);
        }

        // A rasterizer may hand back a palette image, where a pixel is an index and not a colour.
        // Everything below reads colours, so the image is converted once, here.
        if (!imagepalettetotruecolor($image)) {
            throw new RuntimeException('Could not read the colours of ' . $path);
        }

        return $image;
    }

    /**
     * The page reduced to a reviewable size, averaging the pixels it drops so that a lost hairline
     * or a blurred edge still changes the result.
     */
    public static function reduce(GdImage $image, int $divisor = self::SNAPSHOT_DIVISOR): GdImage
    {
        $width = max(1, (int) ceil(imagesx($image) / $divisor));
        $height = max(1, (int) ceil(imagesy($image) / $divisor));
        $reduced = imagecreatetruecolor($width, $height);
        imagecopyresampled($reduced, $image, 0, 0, 0, 0, $width, $height, imagesx($image), imagesy($image));

        return $reduced;
    }

    public static function save(GdImage $image, string $path): void
    {
        if (!imagepng($image, $path, 9)) {
            throw new RuntimeException('Could not write the image ' . $path);
        }
    }

    /**
     * The mean absolute difference per colour channel between two images of the same size, from 0
     * (identical) to 255. Anti-aliasing moves this by a fraction of a level; a changed logo, a
     * substituted font or a clipped image moves it by whole levels.
     */
    public static function difference(GdImage $left, GdImage $right): float
    {
        if (imagesx($left) !== imagesx($right) || imagesy($left) !== imagesy($right)) {
            throw new RuntimeException('Two images of different sizes cannot be compared');
        }

        $total = 0;

        for ($y = 0; $y < imagesy($left); ++$y) {
            for ($x = 0; $x < imagesx($left); ++$x) {
                $a = (int) imagecolorat($left, $x, $y);
                $b = (int) imagecolorat($right, $x, $y);
                $total += abs((($a >> 16) & 0xFF) - (($b >> 16) & 0xFF))
                    + abs((($a >> 8) & 0xFF) - (($b >> 8) & 0xFF))
                    + abs(($a & 0xFF) - ($b & 0xFF));
            }
        }

        return $total / (imagesx($left) * imagesy($left) * 3);
    }

    /**
     * How sharp a region is: the mean squared brightness step between neighbouring pixels. Blurring
     * splits one hard step into several small ones, and squaring makes that split fall, so a soft
     * image scores far lower than the same image drawn sharply.
     */
    public static function sharpness(GdImage $image, int $left, int $top, int $width, int $height): float
    {
        $steps = 0;
        $count = 0;

        for ($y = $top; $y < $top + $height; ++$y) {
            for ($x = $left; $x < $left + $width - 1; ++$x) {
                $step = self::brightness($image, $x, $y) - self::brightness($image, $x + 1, $y);
                $steps += $step * $step;
                ++$count;
            }
        }

        return $count === 0 ? 0.0 : $steps / $count;
    }

    /**
     * The box the ink occupies inside a region: the first and last row and column darker than the
     * paper. A drawing cut off by its frame touches the region's edge.
     *
     * @return array{left: int, top: int, right: int, bottom: int}
     */
    public static function inkBox(
        GdImage $image,
        int $left,
        int $top,
        int $width,
        int $height,
        int $tolerance = 24,
    ): array {
        return self::box($image, $left, $top, $width, $height, 0, 255 - $tolerance);
    }

    /**
     * The box the light marks occupy inside a region: what is written in white on a coloured band.
     *
     * @return array{left: int, top: int, right: int, bottom: int}
     */
    public static function lightBox(
        GdImage $image,
        int $left,
        int $top,
        int $width,
        int $height,
        int $threshold = 230,
    ): array {
        return self::box($image, $left, $top, $width, $height, $threshold, 255);
    }

    /**
     * The box the pixels whose brightness falls inside the given range occupy.
     *
     * @return array{left: int, top: int, right: int, bottom: int}
     */
    private static function box(
        GdImage $image,
        int $left,
        int $top,
        int $width,
        int $height,
        int $from,
        int $to,
    ): array {
        $minX = $left + $width;
        $minY = $top + $height;
        $maxX = $left;
        $maxY = $top;

        for ($y = $top; $y < $top + $height; ++$y) {
            for ($x = $left; $x < $left + $width; ++$x) {
                $brightness = self::brightness($image, $x, $y);

                if ($brightness >= $from && $brightness <= $to) {
                    $minX = min($minX, $x);
                    $minY = min($minY, $y);
                    $maxX = max($maxX, $x);
                    $maxY = max($maxY, $y);
                }
            }
        }

        return ['left' => $minX, 'top' => $minY, 'right' => $maxX, 'bottom' => $maxY];
    }

    private static function brightness(GdImage $image, int $x, int $y): int
    {
        $colour = (int) imagecolorat($image, $x, $y);

        return (int) round(
            0.299 * (($colour >> 16) & 0xFF) + 0.587 * (($colour >> 8) & 0xFF) + 0.114 * ($colour & 0xFF),
        );
    }
}
