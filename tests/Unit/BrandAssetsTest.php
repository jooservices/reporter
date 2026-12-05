<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Unit;

use JOOservices\Reporter\Tests\Support\Raster;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The committed artwork must stay what the reports expect: the right size, transparent where a mark
 * has to sit on a coloured band, and print-capable for a cover.
 */
final class BrandAssetsTest extends TestCase
{
    #[DataProvider('marks')]
    public function testAMarkIsSquareTransparentAndLargeEnoughToPrint(string $file): void
    {
        $path = $this->asset($file);
        $size = getimagesize($path);

        self::assertIsArray($size);
        self::assertSame(512, $size[0], $file . ': width');
        self::assertSame(512, $size[1], $file . ': height');

        $image = imagecreatefrompng($path);
        self::assertInstanceOf(\GdImage::class, $image);

        $index = imagecolorat($image, 2, 2);
        self::assertIsInt($index, $file . ': the corner pixel must be readable');
        $corner = imagecolorsforindex($image, $index);

        self::assertSame(127, $corner['alpha'], $file . ': the corner must be transparent');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function marks(): iterable
    {
        yield 'hospital' => ['hospital-logo.png'];
        yield 'school' => ['school-logo.png'];
    }

    #[DataProvider('covers')]
    public function testACoverIsA4AtPrintResolution(string $file): void
    {
        $size = getimagesize($this->asset($file));

        self::assertIsArray($size);
        self::assertSame(1240, $size[0], $file . ': A4 width at 150 dpi');
        self::assertSame(1754, $size[1], $file . ': A4 height at 150 dpi');
        self::assertSame(
            1.41,
            round($size[1] / $size[0], 2),
            $file . ': the page keeps the A4 ratio',
        );
    }

    #[DataProvider('covers')]
    public function testACoverNeverCutsOffItsOwnLabel(string $file): void
    {
        $image = Raster::load($this->asset($file));
        $width = imagesx($image);

        // The institution's name is written in white on the coloured band at the top. If the name is
        // wider than the artwork, its last letters run off the right edge, which no reader can read
        // and no later layout can repair. The band's ink must stop before the edge.
        $band = Raster::lightBox($image, 360, 150, $width - 360, 180);
        $margin = $width - 1 - $band['right'];

        self::assertGreaterThanOrEqual(
            40,
            $margin,
            $file . ': the label reaches within ' . $margin . ' pixels of the right edge',
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function covers(): iterable
    {
        yield 'hospital' => ['hospital-cover.png'];
        yield 'school' => ['school-cover.png'];
    }

    private function asset(string $file): string
    {
        $path = dirname(__DIR__) . '/Fixtures/brand/' . $file;

        self::assertFileExists($path, 'regenerate it with tools/build-brand-assets');

        return $path;
    }
}
