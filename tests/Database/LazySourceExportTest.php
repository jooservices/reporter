<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Database;

use DateTimeZone;
use JOOservices\Reporter\Control\Cancellation;
use JOOservices\Reporter\Control\ExportControl;
use JOOservices\Reporter\Control\Limits;
use JOOservices\Reporter\Control\NeverCancelled;
use JOOservices\Reporter\Exception\ExportCancelledException;
use JOOservices\Reporter\Exception\LimitExceededException;
use JOOservices\Reporter\Exporter\ExporterRegistry;
use JOOservices\Reporter\Exporter\Format\Csv\CsvExporter;
use JOOservices\Reporter\ExportRequest;
use JOOservices\Reporter\Format;
use JOOservices\Reporter\Formatter\FormatterRegistry;
use JOOservices\Reporter\Planner;
use JOOservices\Reporter\Report\Column;
use JOOservices\Reporter\Report\ColumnType;
use JOOservices\Reporter\Report\ReportDefinition;
use JOOservices\Reporter\Report\ReportInput;
use JOOservices\Reporter\Report\ReportPlan;
use JOOservices\Reporter\Report\ReportRegistry;
use JOOservices\Reporter\ReportService;
use JOOservices\Reporter\Target\FileTarget;
use JOOservices\Reporter\Tests\Support\CountingRowSourceFactory;
use JOOservices\Reporter\Tests\Support\FixtureDatabase;
use JOOservices\Reporter\Tests\Support\PdoRowSourceFactory;
use PHPUnit\Framework\TestCase;

/**
 * One-pass exports over real database cursors and over a source far larger than memory: the package
 * must consume each source once, release it, and never grow with the row count.
 */
final class LazySourceExportTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $directory = sys_get_temp_dir() . '/jrpt-lazy-' . bin2hex(random_bytes(6));
        mkdir($directory);
        $this->directory = $directory;
        FixtureDatabase::rebuild('hospital');
        FixtureDatabase::rebuild('school');
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory . '/*') ?: [] as $leftover) {
            unlink($leftover);
        }

        rmdir($this->directory);
    }

    public function testExportsTheHospitalEncountersFromACursorAndClosesIt(): void
    {
        $sources = new PdoRowSourceFactory(FixtureDatabase::connection(), <<<'SQL'
            SELECT d.name AS department,
                   p.code AS patient,
                   to_char(e.started_at AT TIME ZONE 'Asia/Ho_Chi_Minh', 'YYYY-MM-DD') AS started_on,
                   to_char(i.total, 'FM999999999.00') AS invoiced
            FROM hospital.encounter e
            JOIN hospital.department d ON d.id = e.department_id
            JOIN hospital.appointment a ON a.id = e.appointment_id
            JOIN hospital.patient p ON p.id = a.patient_id
            JOIN hospital.invoice i ON i.encounter_id = e.id
            WHERE (e.started_at AT TIME ZONE 'Asia/Ho_Chi_Minh')::date
                  BETWEEN DATE '2026-11-01' AND DATE '2026-11-30'
            ORDER BY e.id
            SQL);

        $path = $this->directory . '/hospital-encounters.csv';
        $result = $this->service('hospital-encounters', [
            new Column('department', 'Khoa'),
            new Column('patient', 'Mã bệnh nhân'),
            new Column('started_on', 'Ngày khám'),
            new Column('invoiced', 'Hóa đơn', ColumnType::Decimal),
        ], $sources)->export($this->request('hospital-encounters'), new FileTarget($path));

        self::assertSame(5, $result->rows->written, 'five encounters fall inside the local period');
        self::assertSame(5, $result->rows->read);
        self::assertNotNull($sources->last);
        self::assertTrue($sources->last->closed, 'the cursor is released');

        $lines = file($path, FILE_IGNORE_NEW_LINES) ?: [];

        self::assertSame('Khoa,Mã bệnh nhân,Ngày khám,Hóa đơn', $lines[0]);
        self::assertSame('Nội tổng hợp,BN-0001,2026-11-01,250000.00', $lines[1]);
        self::assertSame('Nhi khoa,BN-0003,2026-11-18,250000.00', $lines[4]);
        self::assertCount(
            (int) FixtureDatabase::count(
                "SELECT count(*) FROM hospital.encounter e
                 WHERE (e.started_at AT TIME ZONE 'Asia/Ho_Chi_Minh')::date
                       BETWEEN DATE '2026-11-01' AND DATE '2026-11-30'",
            ) + 1,
            $lines,
            'the artifact carries exactly the rows the oracle counts, plus the header',
        );
    }

    public function testExportsTheSchoolEnrollmentsFromACursor(): void
    {
        $sources = new PdoRowSourceFactory(FixtureDatabase::connection(), <<<'SQL'
            SELECT s.code AS student, c.code AS course,
                   to_char(e.enrolled_on, 'YYYY-MM-DD') AS enrolled_on
            FROM school.enrollment e
            JOIN school.class cl ON cl.id = e.class_id
            JOIN school.course c ON c.id = cl.course_id
            JOIN school.student s ON s.id = e.student_id
            WHERE cl.term_id = 2 AND e.withdrawn_on IS NULL
            ORDER BY s.code, c.code
            SQL);

        $path = $this->directory . '/school-enrollments.csv';
        $result = $this->service('school-enrollments', [
            new Column('student', 'Mã học sinh'),
            new Column('course', 'Môn'),
            new Column('enrolled_on', 'Ngày đăng ký'),
        ], $sources)->export($this->request('school-enrollments'), new FileTarget($path));

        self::assertSame(4, $result->rows->written, 'the withdrawn enrolment is not active');
        self::assertStringStartsWith(
            "Mã học sinh,Môn,Ngày đăng ký\r\nHS-0001,LIT-11,2026-09-07\r\n",
            (string) file_get_contents($path),
        );
    }

    public function testConsumesASourceFarLargerThanMemoryWithoutGrowing(): void
    {
        $rows = 200_000;
        $sources = new CountingRowSourceFactory($rows);
        $path = $this->directory . '/large.csv';
        $service = $this->service('large', [
            new Column('department', 'Khoa'),
            new Column('note', 'Ghi chú'),
            new Column('people', 'Số người', ColumnType::Integer),
        ], $sources);

        gc_collect_cycles();
        $before = memory_get_peak_usage(true);
        $result = $service->export($this->request('large'), new FileTarget($path));
        $growth = memory_get_peak_usage(true) - $before;

        self::assertSame($rows, $result->rows->written);
        self::assertSame(1, $sources->opened, 'the source is opened once');
        self::assertGreaterThan(5_000_000, $result->file->bytes, 'the artifact really holds the rows');
        self::assertLessThan(
            2_097_152,
            $growth,
            sprintf('memory grew by %d bytes while writing %d rows', $growth, $rows),
        );
    }

    public function testStopsALongExportAtItsRowLimitAndPublishesNothing(): void
    {
        $path = $this->directory . '/limited.csv';
        $service = $this->service('large', [
            new Column('department', 'Khoa'),
            new Column('note', 'Ghi chú'),
            new Column('people', 'Số người', ColumnType::Integer),
        ], new CountingRowSourceFactory(100_000));

        try {
            $service->export(
                $this->request('large'),
                new FileTarget($path),
                new ExportControl(new Limits(maxRows: 1000), new NeverCancelled(), 100),
            );
            self::fail('an export past its row limit must not publish');
        } catch (LimitExceededException $failure) {
            self::assertSame('maxRows', $failure->context()['limit']);
            self::assertFileDoesNotExist($path);
            self::assertSame([], glob($this->directory . '/*.part') ?: []);
        }
    }

    public function testStopsALongExportTheCallerCancelsAndPublishesNothing(): void
    {
        $path = $this->directory . '/cancelled.csv';
        $service = $this->service('large', [
            new Column('department', 'Khoa'),
            new Column('note', 'Ghi chú'),
            new Column('people', 'Số người', ColumnType::Integer),
        ], new CountingRowSourceFactory(100_000));

        $cancelAfterFirstCheck = new class implements Cancellation {
            private int $asked = 0;

            public function isCancelled(): bool
            {
                ++$this->asked;

                return $this->asked > 1;
            }
        };

        try {
            $service->export(
                $this->request('large'),
                new FileTarget($path),
                new ExportControl(new Limits(), $cancelAfterFirstCheck, 50),
            );
            self::fail('a cancelled export must not publish');
        } catch (ExportCancelledException $failure) {
            self::assertSame(100, $failure->context()['rows']);
            self::assertFileDoesNotExist($path);
        }
    }

    /**
     * @param list<Column> $columns
     */
    private function service(string $reportId, array $columns, object $sources): ReportService
    {
        $definition = new class ($reportId, $columns, $sources) implements ReportDefinition {
            /**
             * @param list<Column> $columns
             */
            public function __construct(
                private readonly string $reportId,
                private readonly array $columns,
                private readonly object $sources,
            ) {
            }

            public function id(): string
            {
                return $this->reportId;
            }

            public function plan(ReportInput $input): ReportPlan
            {
                /** @var \JOOservices\Reporter\Report\RowSourceFactory $sources */
                $sources = $this->sources;

                return new ReportPlan(
                    $this->reportId,
                    $this->columns,
                    $sources,
                    new DateTimeZone('Asia/Ho_Chi_Minh'),
                );
            }
        };

        $formatters = new FormatterRegistry();

        return new ReportService(
            new Planner(
                new ReportRegistry([$definition]),
                new ExporterRegistry([new CsvExporter()]),
                $formatters,
                new DateTimeZone('Asia/Ho_Chi_Minh'),
            ),
            $formatters,
        );
    }

    private function request(string $reportId): ExportRequest
    {
        return new ExportRequest($reportId, ReportInput::ofRows([]), Format::CSV);
    }
}
