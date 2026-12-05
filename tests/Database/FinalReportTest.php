<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Database;

use JOOservices\Reporter\Tests\Support\FixtureDatabase;
use JOOservices\Reporter\Tests\Support\Pdf;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The two finished reports, built by the published example from the reference databases and read back
 * as a reader receives them: the figures must be the ones the reviewed oracle computed, the covers
 * must carry the institution's artwork, the fonts must be embedded, and no placeholder wording may
 * survive anywhere in the document.
 */
final class FinalReportTest extends TestCase
{
    /**
     * Wording that would betray an unfinished report. A real operational document contains none of
     * it, in any case.
     */
    private const PLACEHOLDERS = [
        'lorem', 'ipsum', 'todo', 'tbd', 'tba', 'placeholder', 'sample text', 'dummy',
        'xxx', 'foo', 'bar', 'test report', 'n/a', 'chưa có dữ liệu', 'đang cập nhật',
    ];

    private string $directory;

    protected function setUp(): void
    {
        FixtureDatabase::rebuild('hospital');
        FixtureDatabase::rebuild('school');
        Pdf::requireTools();

        $directory = sys_get_temp_dir() . '/jrpt-final-' . bin2hex(random_bytes(6));
        mkdir($directory);
        $this->directory = $directory;
        $this->buildReports();
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory . '/*') ?: [] as $leftover) {
            unlink($leftover);
        }

        rmdir($this->directory);
    }

    #[DataProvider('reports')]
    public function testEachReportIsAnA4DocumentWithACoverAndEmbeddedFonts(string $name): void
    {
        $path = $this->directory . '/' . $name . '.pdf';

        self::assertFileExists($path);
        self::assertStringStartsWith('%PDF-', (string) file_get_contents($path));

        $info = Pdf::info($path);

        self::assertGreaterThanOrEqual(2, (int) $info['Pages'], 'a cover and at least one page of figures');
        self::assertStringContainsString('(A4)', $info['Page size'], 'the template declares A4');

        foreach (Pdf::fonts($path) as $font) {
            self::assertSame('yes', $font['emb'], $font['name'] . ' is not embedded, so it can be substituted');
        }

        $cover = array_values(array_filter(Pdf::images($path), static fn (array $image): bool => $image['page'] === 1));

        self::assertCount(3, $cover, 'the cover carries the cover art, the mark and the mark transparency');
        self::assertSame([1240, 1754], [$cover[0]['width'], $cover[0]['height']], 'the cover art at full size');
        self::assertSame([512, 512], [$cover[1]['width'], $cover[1]['height']], 'the mark at full size');
        self::assertGreaterThanOrEqual(150, $cover[0]['x-ppi'], 'the cover art is placed at print resolution');
        self::assertGreaterThanOrEqual(300, $cover[1]['x-ppi'], 'the mark is placed at print resolution');
    }

    #[DataProvider('reports')]
    public function testNoPlaceholderWordingSurvivesInAFinishedReport(string $name): void
    {
        $text = mb_strtolower(Pdf::text($this->directory . '/' . $name . '.pdf'));

        foreach (self::PLACEHOLDERS as $placeholder) {
            self::assertStringNotContainsString($placeholder, $text, $name . ': placeholder wording');
        }
    }

    public function testTheClinicReportCarriesTheFiguresTheOracleComputed(): void
    {
        $expected = FixtureDatabase::expected('hospital');
        $text = Pdf::text($this->directory . '/clinic-outpatient.pdf');
        $flat = $this->flatten($text);

        self::assertStringContainsString('Phòng khám Đa khoa An Khang', $text, 'the clinic names itself');
        self::assertStringContainsString('Tháng 11 năm 2026 (01/11/2026 – 30/11/2026)', $this->oneLine($text));
        self::assertStringContainsString('06/12/2026 09:00 (Asia/Ho_Chi_Minh)', $this->oneLine($text));

        $encounters = (int) $expected['encounters_by_department|Nội tổng hợp']
            + (int) $expected['encounters_by_department|Nhi khoa'];
        $services = (int) $expected['service_quantity|SV-CONS']
            + (int) $expected['service_quantity|SV-ECHO']
            + (int) $expected['service_quantity|SV-LAB'];

        self::assertSame($encounters, substr_count($text, 'BN-'), 'one row per encounter of the period');
        self::assertStringContainsString('Tổng số lượt khám trong kỳ: ' . $encounters, $this->oneLine($text));
        self::assertStringContainsString((string) $services, $text, 'the services performed');

        $payers = [
            'net_by_payer|Bảo hiểm Y tế Quốc gia' => 'insurer',
            'net_by_payer|Người bệnh tự chi trả' => 'self',
        ];

        foreach ($payers as $key => $label) {
            self::assertStringContainsString(
                $this->amount($expected[$key]),
                $flat,
                $label . ': the net amount the oracle computed is not on the page',
            );
        }

        self::assertStringContainsString('Nộitổnghợp', $flat, 'the department names survive the renderer');
        self::assertStringContainsString('Nhikhoa', $flat);
        self::assertStringContainsString('BS.TrầnMinhQuân', $flat, 'the clinician names survive');
    }

    public function testTheSchoolReportCarriesTheFiguresTheOracleComputed(): void
    {
        $expected = FixtureDatabase::expected('school');
        $text = Pdf::text($this->directory . '/school-term.pdf');
        $flat = $this->flatten($text);
        $line = $this->oneLine($text);

        self::assertStringContainsString('Trường THPT Nguyễn Hiền', $text, 'the school names itself');
        self::assertStringContainsString('Học kỳ 1 2026-2027 · 07/09/2026 – 18/12/2026', $line);

        self::assertStringContainsString(
            $expected['attendance_present|all'] . '/' . $expected['attendance_denominator|all'],
            $flat,
            'the attendance the oracle counted',
        );
        self::assertStringContainsString($this->amount($expected['net_billed|all']), $flat, 'the billed total');
        self::assertStringContainsString($this->amount($expected['paid|all']), $flat, 'the paid total');
        self::assertStringContainsString('Tổng số lớp trong học kỳ: 2', $line);

        foreach (['grade_average|MATH-11' => 'Toán 11', 'grade_average|LIT-11' => 'Ngữ văn 11'] as $key => $course) {
            self::assertStringContainsString($expected[$key], $text, $course . ': the average mark');
        }

        self::assertStringContainsString('CôNguyễnThịMai', $flat, 'the instructor names survive');
        self::assertStringContainsString('ThầyHoàngĐứcLong', $flat);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function reports(): iterable
    {
        yield 'clinic' => ['clinic-outpatient'];
        yield 'school' => ['school-term'];
    }

    /**
     * Runs the published example exactly as a developer would, with a fixed report date so the
     * document is reproducible.
     */
    private function buildReports(): void
    {
        $command = sprintf(
            'cd %s && REPORTER_PREPARED_AT=%s php examples/pdf/export.php %s 2>&1',
            escapeshellarg(dirname(__DIR__, 2)),
            escapeshellarg('2026-12-06T09:00:00+07:00'),
            escapeshellarg($this->directory),
        );
        $output = [];
        $status = 0;
        exec($command, $output, $status);
        $text = implode("\n", $output);

        self::assertSame(0, $status, 'the example must run cleanly: ' . $text);
        self::assertStringNotContainsString('Warning', $text);
    }

    /**
     * The amount as the report presents it: the Vietnamese grouping, without the decimal part the
     * oracle carries.
     */
    private function amount(string $oracle): string
    {
        return number_format((float) $oracle, 0, ',', '.');
    }

    /**
     * The text without any whitespace, for a value the layout may have wrapped.
     */
    private function flatten(string $text): string
    {
        return (string) preg_replace('/\s+/u', '', $text);
    }

    /**
     * The text with every run of whitespace reduced to one space, for a sentence the layout wrapped.
     */
    private function oneLine(string $text): string
    {
        return (string) preg_replace('/\s+/u', ' ', $text);
    }
}
