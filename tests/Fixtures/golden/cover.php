<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Fixtures\Golden;

use GdImage;
use JOOservices\Reporter\Tests\Support\Raster;
use RuntimeException;

/**
 * The approved covers of the two finished reports. A cover is the one page where artwork, fonts and
 * layout all show at once, so it is approved as an image: page one rasterized at print resolution and
 * reduced to a size a reviewer can look at and a repository can carry.
 */
final class CoverSnapshots
{
    /** The resolution the cover is rasterized at before it is measured. */
    public const DPI = 300;

    /**
     * How far the mean pixel difference per channel may move, in levels out of 255. Anti-aliasing
     * and font hinting move it by hundredths; a changed logo, a substituted font or a clipped image
     * moves it by whole levels.
     */
    public const TOLERANCE = 0.75;

    private static ?string $directory = null;

    /**
     * Renders both reports and rasterizes page one of each.
     *
     * @return array<string, string> report id => path of the rasterized page
     */
    public static function render(): array
    {
        $directory = self::directory();
        GoldenPdf::build($directory);
        $pages = [];

        foreach (GoldenPdf::REPORTS as $report) {
            $pages[$report] = Raster::rasterize($directory . '/' . $report . '.pdf', 1, self::DPI, $directory);
        }

        return $pages;
    }

    public static function reduced(string $page): GdImage
    {
        return Raster::reduce(Raster::load($page));
    }

    public static function approvedPath(string $report): string
    {
        return __DIR__ . '/covers/' . $report . '-cover.png';
    }

    public static function write(GdImage $image, string $path): void
    {
        Raster::save($image, $path);
    }

    /**
     * The mean difference per colour channel between a freshly reduced cover and the approved one.
     */
    public static function compare(GdImage $reduced, string $approved): float
    {
        if (!is_file($approved)) {
            throw new RuntimeException('There is no approved cover at ' . $approved);
        }

        return Raster::difference($reduced, Raster::load($approved));
    }

    /**
     * Removes the working directory the renders and rasters were written to.
     */
    public static function clean(): void
    {
        if (self::$directory === null) {
            return;
        }

        foreach (glob(self::$directory . '/*') ?: [] as $leftover) {
            unlink($leftover);
        }

        rmdir(self::$directory);
        self::$directory = null;
    }

    private static function directory(): string
    {
        if (self::$directory !== null) {
            return self::$directory;
        }

        $directory = sys_get_temp_dir() . '/jrpt-cover-' . bin2hex(random_bytes(6));

        if (!mkdir($directory) && !is_dir($directory)) {
            throw new RuntimeException('Could not create ' . $directory);
        }

        return self::$directory = $directory;
    }
}
