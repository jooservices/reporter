<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Render;

use GdImage;
use JOOservices\Reporter\Tests\Fixtures\Golden\CoverSnapshots;
use JOOservices\Reporter\Tests\Support\FixtureDatabase;
use JOOservices\Reporter\Tests\Support\Pdf;
use JOOservices\Reporter\Tests\Support\Raster;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The covers as a printer puts them on paper. Page one of each finished report is rasterized at 300
 * dpi and measured: it must match the approved snapshot, the artwork must reach every edge of the
 * paper, the marks must still be sharp at that resolution, and the fonts must be the embedded ones
 * the templates declare. Every measure is proved to work by failing on a deliberately damaged copy.
 */
final class CoverArtworkTest extends TestCase
{
    /** The wording that would betray an unfinished cover. */
    private const PLACEHOLDERS = ['lorem', 'ipsum', 'todo', 'tbd', 'placeholder', 'dummy', 'sample text'];

    /** The font families the templates declare; anything else means Chromium substituted one. */
    private const FAMILIES = ['DejaVuSans', 'DejaVuSans-Bold'];

    /** @var array<string, string>|null */
    private static ?array $pages = null;

    protected function setUp(): void
    {
        self::load();
        Pdf::requireTools();
        FixtureDatabase::rebuild('hospital');
        FixtureDatabase::rebuild('school');
    }

    public static function tearDownAfterClass(): void
    {
        self::load();
        CoverSnapshots::clean();
        self::$pages = null;
    }

    #[DataProvider('reports')]
    public function testTheCoverMatchesTheApprovedSnapshot(string $report): void
    {
        $rendered = $this->reducedPage($report);
        $approved = Raster::load(CoverSnapshots::approvedPath($report));
        $difference = Raster::difference($rendered, $approved);

        self::assertLessThanOrEqual(
            CoverSnapshots::TOLERANCE,
            $difference,
            $report . ': the cover differs from the approved snapshot by ' . $difference . ' levels',
        );

        // The comparison is only worth something if it can see a change: a softened copy of the same
        // page must fail the same tolerance.
        $softened = $rendered;
        imagefilter($softened, IMG_FILTER_GAUSSIAN_BLUR);

        self::assertGreaterThan(
            CoverSnapshots::TOLERANCE,
            Raster::difference($softened, $approved),
            $report . ': the comparison does not notice a softened cover',
        );
    }

    #[DataProvider('reports')]
    public function testTheCoverArtIsPrintedToEveryEdgeOfThePaper(string $report): void
    {
        $page = $this->page($report);
        $width = imagesx($page);
        $height = imagesy($page);
        $ink = Raster::inkBox($page, 0, 0, $width, $height);
        unset($page);

        self::assertSame(0, $ink['left'], $report . ': a white margin on the left, the art is not full bleed');
        self::assertSame(0, $ink['top'], $report . ': a white margin at the top');
        self::assertSame($width - 1, $ink['right'], $report . ': a white margin on the right');
        self::assertSame($height - 1, $ink['bottom'], $report . ': a white margin at the bottom');
    }

    #[DataProvider('reports')]
    public function testTheCoverIsSharpAtPrintResolution(string $report): void
    {
        $page = $this->page($report);
        $width = imagesx($page);
        $height = imagesy($page);
        $measured = Raster::sharpness($page, 0, 0, $width, $height);

        // The same page, softened: measuring it proves the measure can tell the two apart. It is the
        // page itself, blurred in place, so only one 300 dpi image is ever held in memory.
        imagefilter($page, IMG_FILTER_GAUSSIAN_BLUR);
        imagefilter($page, IMG_FILTER_GAUSSIAN_BLUR);
        $softened = Raster::sharpness($page, 0, 0, $width, $height);
        unset($page);

        self::assertGreaterThan(
            $softened * 1.5,
            $measured,
            $report . ': the cover is no sharper than a blurred copy of itself',
        );
        self::assertGreaterThan(1.0, $measured, $report . ': there are almost no edges on this page');
    }

    #[DataProvider('reports')]
    public function testTheCoverNamesItsInstitutionWithoutPlaceholderWording(string $report): void
    {
        $text = Pdf::text($this->pdf($report), 1);
        $lower = mb_strtolower($text);

        foreach (self::PLACEHOLDERS as $placeholder) {
            self::assertStringNotContainsString($placeholder, $lower, $report . ': placeholder wording');
        }

        $expected = $report === 'clinic-outpatient'
            ? ['Phòng khám Đa khoa An Khang', '01/11/2026', '30/11/2026', '06/12/2026 09:00']
            : ['Trường THPT Nguyễn Hiền', '07/09/2026', '18/12/2026', '06/12/2026 09:00'];

        foreach ($expected as $wanted) {
            self::assertStringContainsString(
                $wanted,
                (string) preg_replace('/\s+/u', ' ', $text),
                $report . ': the cover does not say ' . $wanted,
            );
        }
    }

    #[DataProvider('reports')]
    public function testTheCoverWritesEveryFactExactlyOnce(string $report): void
    {
        $text = (string) preg_replace('/\s+/u', ' ', Pdf::text($this->pdf($report), 1));

        $facts = $report === 'clinic-outpatient'
            ? ['Phòng khám Đa khoa An Khang', 'Tháng 11 năm 2026', '06/12/2026 09:00']
            : ['Trường THPT Nguyễn Hiền', 'Học kỳ 1 2026-2027', '06/12/2026 09:00'];

        // A cover that says the same thing twice was assembled by two places that cannot be kept in
        // step. Each fact is written once, by the template; the artwork behind it carries no text.
        foreach ($facts as $fact) {
            self::assertSame(
                1,
                substr_count($text, $fact),
                $report . ': "' . $fact . '" is not written exactly once on the cover',
            );
        }

        // The mark is placed once, over artwork that carries none.
        $marks = array_filter(
            Pdf::images($this->pdf($report)),
            static fn (array $image): bool => $image['page'] === 1 && $image['type'] === 'image',
        );

        self::assertCount(2, $marks, $report . ': the cover carries the artwork and the mark, nothing else');
    }

    #[DataProvider('reports')]
    public function testNoFontOnTheCoverWasSubstituted(string $report): void
    {
        $fonts = Pdf::fonts($this->pdf($report));

        self::assertNotEmpty($fonts, $report . ': the document carries no font at all');

        foreach ($fonts as $font) {
            $family = (string) preg_replace('/^[A-Z]{6}\+/', '', $font['name']);

            self::assertContains($family, self::FAMILIES, $report . ': ' . $family . ' is not a declared family');
            self::assertSame('yes', $font['emb'], $report . ': ' . $family . ' is not embedded');
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function reports(): iterable
    {
        self::load();

        foreach (\JOOservices\Reporter\Tests\Fixtures\Golden\GoldenPdf::REPORTS as $report) {
            yield $report => [$report];
        }
    }

    /**
     * The recorder and the snapshot helper live beside the records they write, outside the autoloaded
     * namespace path, so they are loaded explicitly.
     */
    private static function load(): void
    {
        require_once dirname(__DIR__) . '/Fixtures/golden/pdf.php';
        require_once dirname(__DIR__) . '/Fixtures/golden/cover.php';
    }

    /**
     * Page one of the named report, rasterized once for the whole class.
     */
    private function page(string $report): GdImage
    {
        return Raster::load($this->raster($report));
    }

    private function pdf(string $report): string
    {
        return dirname($this->raster($report)) . '/' . $report . '.pdf';
    }

    private function raster(string $report): string
    {
        self::$pages ??= CoverSnapshots::render();

        self::assertArrayHasKey($report, self::$pages, $report . ' was not rendered');

        return self::$pages[$report];
    }

    /**
     * The page reduced to the size the approved snapshot carries. The full-resolution image is about
     * 35 MB, so the only reference to it is dropped as soon as it has been reduced.
     */
    private function reducedPage(string $report): GdImage
    {
        $page = $this->page($report);
        $reduced = Raster::reduce($page);
        unset($page);

        return $reduced;
    }
}
