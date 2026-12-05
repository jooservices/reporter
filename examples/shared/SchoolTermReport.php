<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Examples;

use DateTimeImmutable;
use DateTimeZone;
use JOOservices\Reporter\Report\Column;
use JOOservices\Reporter\Report\ColumnType;
use JOOservices\Reporter\Report\ReportDefinition;
use JOOservices\Reporter\Report\ReportInput;
use JOOservices\Reporter\Report\ReportPlan;
use PDO;

/**
 * The school's end-of-term report: a cover, the figures of the term and one row per class with its
 * enrolment, attendance and average mark. Withdrawn enrolments and superseded marks are excluded by
 * the queries, which is exactly what the reviewed oracle checks.
 */
final readonly class SchoolTermReport implements ReportDefinition
{
    private const TERM = 2;

    public function __construct(
        private PDO $connection,
        private DateTimeImmutable $preparedAt,
        private VietnameseAmountFormatter $amounts = new VietnameseAmountFormatter(),
    ) {
    }

    public function id(): string
    {
        return 'school-term';
    }

    public function plan(ReportInput $input): ReportPlan
    {
        $timezone = new DateTimeZone('Asia/Ho_Chi_Minh');

        return new ReportPlan(
            $this->id(),
            [
                new Column('course', 'Môn học / Course'),
                new Column('code', 'Mã môn'),
                new Column('instructor', 'Giáo viên'),
                new Column('room', 'Phòng'),
                new Column('students', 'Sĩ số', ColumnType::Integer),
                new Column('attendance', 'Tỷ lệ đi học'),
                new Column('average', 'Điểm trung bình'),
            ],
            new PdoCursorSource($this->connection, self::ROWS),
            $timezone,
            $this->variables($timezone),
        );
    }

    /**
     * @return array<string, scalar|null>
     */
    private function variables(DateTimeZone $timezone): array
    {
        $prepared = $this->preparedAt->setTimezone($timezone);

        return [
            'template' => 'school-term',
            'engine' => 'gotenberg',
            'organisation' => $this->single('SELECT name FROM school.institution WHERE id = 1'),
            'title' => 'Báo cáo kết quả học kỳ',
            'subtitle' => 'End-of-term academic report',
            'term' => $this->single('SELECT name FROM school.term WHERE id = ?', [(string) self::TERM]),
            'period' => $this->single(self::PERIOD, [(string) self::TERM]),
            'prepared_on' => $prepared->format('d/m/Y H:i') . ' (' . $timezone->getName() . ')',
            'prepared_by' => 'Phòng Đào tạo',
            'students' => $this->single(self::STUDENTS, [(string) self::TERM]),
            'classes' => $this->single(self::CLASSES, [(string) self::TERM]),
            'sessions' => $this->single(self::SESSIONS, [(string) self::TERM]),
            'present' => $this->single(self::PRESENT, [(string) self::TERM]),
            'attendance_rate' => $this->single(self::ATTENDANCE_RATE, [(string) self::TERM]),
            'withdrawn' => $this->single(self::WITHDRAWN, [(string) self::TERM]),
            'billed' => $this->amounts->format($this->single(self::BILLED, [(string) self::TERM, (string) self::TERM])),
            'paid' => $this->amounts->format($this->single(self::PAID, [(string) self::TERM])),
            'total_label' => 'Tổng số lớp trong học kỳ',
            'method' => 'Sĩ số không tính học sinh đã nghỉ học; điểm trung bình chỉ tính bản ghi điểm '
                . 'còn hiệu lực; học phí đã trừ các khoản điều chỉnh.',
            'confidentiality' => 'Tài liệu nội bộ. Dữ liệu trong báo cáo này là dữ liệu mẫu của một '
                . 'trường học không tồn tại.',
        ];
    }

    /**
     * @param list<string> $parameters
     */
    private function single(string $sql, array $parameters = []): string
    {
        $statement = $this->connection->prepare($sql);
        $statement->execute($parameters);
        $value = $statement->fetchColumn();
        $statement->closeCursor();

        return is_scalar($value) ? (string) $value : '0';
    }

    private const ROWS = <<<'SQL'
        SELECT c.name AS course,
               c.code AS code,
               i.full_name AS instructor,
               coalesce(cl.room, 'Chưa xếp phòng') AS room,
               (SELECT count(*)::int FROM school.enrollment e
                WHERE e.class_id = cl.id AND e.withdrawn_on IS NULL) AS students,
               (SELECT to_char(round(100.0 * count(*) FILTER (WHERE a.status = 'present')
                                     / greatest(count(*), 1), 1), 'FM990.0') || ' %'
                FROM school.attendance a
                JOIN school.enrollment e ON e.id = a.enrollment_id
                WHERE e.class_id = cl.id) AS attendance,
               (SELECT to_char(round(avg(g.score), 2), 'FM990.00')
                FROM school.grade g
                JOIN school.assessment asm ON asm.id = g.assessment_id
                WHERE asm.class_id = cl.id AND g.superseded_by IS NULL) AS average
        FROM school.class cl
        JOIN school.course c ON c.id = cl.course_id
        JOIN school.instructor i ON i.id = cl.instructor_id
        WHERE cl.term_id = 2
        ORDER BY c.code
        SQL;

    private const PERIOD = <<<'SQL'
        SELECT to_char(starts_on, 'DD/MM/YYYY') || ' – ' || to_char(ends_on, 'DD/MM/YYYY')
        FROM school.term WHERE id = ?::int
        SQL;

    private const STUDENTS = <<<'SQL'
        SELECT count(DISTINCT e.student_id)::text
        FROM school.enrollment e
        JOIN school.class cl ON cl.id = e.class_id
        WHERE cl.term_id = ?::int AND e.withdrawn_on IS NULL
        SQL;

    private const CLASSES = 'SELECT count(*)::text FROM school.class WHERE term_id = ?::int';

    private const SESSIONS = <<<'SQL'
        SELECT count(*)::text
        FROM school.attendance a
        JOIN school.enrollment e ON e.id = a.enrollment_id
        JOIN school.class cl ON cl.id = e.class_id
        WHERE cl.term_id = ?::int
        SQL;

    private const PRESENT = <<<'SQL'
        SELECT count(*)::text
        FROM school.attendance a
        JOIN school.enrollment e ON e.id = a.enrollment_id
        JOIN school.class cl ON cl.id = e.class_id
        WHERE cl.term_id = ?::int AND a.status = 'present'
        SQL;

    private const ATTENDANCE_RATE = <<<'SQL'
        SELECT to_char(round(100.0 * count(*) FILTER (WHERE a.status = 'present')
                             / greatest(count(*), 1), 1), 'FM990.0') || ' %'
        FROM school.attendance a
        JOIN school.enrollment e ON e.id = a.enrollment_id
        JOIN school.class cl ON cl.id = e.class_id
        WHERE cl.term_id = ?::int
        SQL;

    private const WITHDRAWN = <<<'SQL'
        SELECT count(*)::text
        FROM school.enrollment e
        JOIN school.class cl ON cl.id = e.class_id
        WHERE cl.term_id = ?::int AND e.withdrawn_on IS NOT NULL
        SQL;

    private const BILLED = <<<'SQL'
        SELECT to_char(sum(i.total) + coalesce((SELECT sum(adj.amount) FROM school.adjustment adj
                   JOIN school.tuition_invoice ti ON ti.id = adj.invoice_id WHERE ti.term_id = ?::int), 0),
                       'FM999999999.00')
        FROM school.tuition_invoice i WHERE i.term_id = ?::int
        SQL;

    private const PAID = <<<'SQL'
        SELECT to_char(sum(p.amount), 'FM999999999.00')
        FROM school.fee_payment p
        JOIN school.tuition_invoice i ON i.id = p.invoice_id
        WHERE i.term_id = ?::int
        SQL;
}
