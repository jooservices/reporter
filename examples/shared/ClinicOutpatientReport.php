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
 * The clinic's monthly outpatient report as a reader receives it: a cover, the figures of the month
 * and the encounter table. The summary figures are read from the same database as the rows, with the
 * queries the clinic's own analyst would write, and they are what the reviewed oracle is compared to.
 */
final readonly class ClinicOutpatientReport implements ReportDefinition
{
    private const PERIOD_START = '2026-11-01';
    private const PERIOD_END = '2026-11-30';

    public function __construct(
        private PDO $connection,
        private DateTimeImmutable $preparedAt,
        private VietnameseAmountFormatter $amounts = new VietnameseAmountFormatter(),
    ) {
    }

    public function id(): string
    {
        return 'clinic-outpatient';
    }

    public function plan(ReportInput $input): ReportPlan
    {
        $timezone = new DateTimeZone('Asia/Ho_Chi_Minh');

        return new ReportPlan(
            $this->id(),
            [
                new Column('department', 'Khoa / Department'),
                new Column('patient', 'Mã bệnh nhân'),
                new Column('clinician', 'Bác sĩ phụ trách'),
                new Column('started_on', 'Ngày khám'),
                new Column('services', 'Số dịch vụ', ColumnType::Integer),
                new Column('invoiced', 'Hóa đơn (VND)', ColumnType::Decimal, 'amount'),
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
        $figures = $this->figures();
        $prepared = $this->preparedAt->setTimezone($timezone);

        return [
            'template' => 'clinic-outpatient',
            'engine' => 'gotenberg',
            'organisation' => $this->single('SELECT name FROM hospital.organization WHERE id = 1'),
            'title' => 'Báo cáo hoạt động khám ngoại trú',
            'subtitle' => 'Monthly outpatient activity report',
            'period' => 'Tháng 11 năm 2026 (01/11/2026 – 30/11/2026)',
            'prepared_on' => $prepared->format('d/m/Y H:i') . ' (' . $timezone->getName() . ')',
            'prepared_by' => 'Phòng Kế hoạch tổng hợp',
            'encounters' => $figures['encounters'],
            'patients' => $figures['patients'],
            'departments' => $figures['departments'],
            'services' => $figures['services'],
            'invoiced' => $this->amounts->format($figures['invoiced']),
            'net_insurer' => $this->amounts->format($figures['net_insurer']),
            'net_self' => $this->amounts->format($figures['net_self']),
            'cancelled' => $figures['cancelled'],
            'open_encounters' => $figures['open_encounters'],
            'total_label' => 'Tổng số lượt khám trong kỳ',
            'method' => 'Số liệu lấy theo giờ địa phương Asia/Ho_Chi_Minh; lượt khám bị hủy không được '
                . 'tính; thực thu là tiền đã thu trừ tiền hoàn lại trên các hóa đơn phát hành trong kỳ.',
            'confidentiality' => 'Tài liệu nội bộ. Dữ liệu trong báo cáo này là dữ liệu mẫu của một cơ '
                . 'sở y tế không tồn tại.',
        ];
    }

    /**
     * @return array<string, string>
     */
    private function figures(): array
    {
        $period = [self::PERIOD_START, self::PERIOD_END];

        return [
            'encounters' => $this->single(self::ENCOUNTERS, $period),
            'patients' => $this->single(self::PATIENTS, $period),
            'departments' => $this->single(self::DEPARTMENTS, $period),
            'services' => $this->single(self::SERVICES, $period),
            'invoiced' => $this->single(self::INVOICED, $period),
            'net_insurer' => $this->single(self::NET_BY_KIND, [...$period, 'insurer']),
            'net_self' => $this->single(self::NET_BY_KIND, [...$period, 'self']),
            'cancelled' => $this->single("SELECT count(*)::text FROM hospital.appointment WHERE status = 'cancelled'"),
            'open_encounters' => $this->single(
                'SELECT count(*)::text FROM hospital.encounter WHERE discharged_at IS NULL',
            ),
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
        SELECT d.name AS department,
               p.code AS patient,
               c.full_name AS clinician,
               to_char(e.started_at AT TIME ZONE 'Asia/Ho_Chi_Minh', 'DD/MM/YYYY HH24:MI') AS started_on,
               (SELECT coalesce(sum(es.quantity), 0)::int
                FROM hospital.encounter_service es WHERE es.encounter_id = e.id) AS services,
               to_char(i.total, 'FM999999999.00') AS invoiced
        FROM hospital.encounter e
        JOIN hospital.department d ON d.id = e.department_id
        JOIN hospital.appointment a ON a.id = e.appointment_id
        JOIN hospital.patient p ON p.id = a.patient_id
        JOIN hospital.clinician c ON c.id = a.clinician_id
        JOIN hospital.invoice i ON i.encounter_id = e.id
        WHERE (e.started_at AT TIME ZONE 'Asia/Ho_Chi_Minh')::date BETWEEN DATE '2026-11-01' AND DATE '2026-11-30'
        ORDER BY e.started_at, e.id
        SQL;

    private const PERIOD_FILTER = <<<'SQL'
        WHERE (e.started_at AT TIME ZONE 'Asia/Ho_Chi_Minh')::date BETWEEN ?::date AND ?::date
        SQL;

    private const ENCOUNTERS = 'SELECT count(*)::text FROM hospital.encounter e ' . self::PERIOD_FILTER;

    private const PATIENTS = <<<'SQL'
        SELECT count(DISTINCT a.patient_id)::text
        FROM hospital.encounter e
        JOIN hospital.appointment a ON a.id = e.appointment_id
        WHERE (e.started_at AT TIME ZONE 'Asia/Ho_Chi_Minh')::date BETWEEN ?::date AND ?::date
        SQL;

    private const DEPARTMENTS = 'SELECT count(DISTINCT e.department_id)::text FROM hospital.encounter e '
        . self::PERIOD_FILTER;

    private const SERVICES = <<<'SQL'
        SELECT coalesce(sum(es.quantity), 0)::text
        FROM hospital.encounter_service es
        JOIN hospital.encounter e ON e.id = es.encounter_id
        WHERE (e.started_at AT TIME ZONE 'Asia/Ho_Chi_Minh')::date BETWEEN ?::date AND ?::date
        SQL;

    private const INVOICED = <<<'SQL'
        SELECT to_char(coalesce(sum(i.total), 0), 'FM999999999.00')
        FROM hospital.invoice i
        JOIN hospital.encounter e ON e.id = i.encounter_id
        WHERE (e.started_at AT TIME ZONE 'Asia/Ho_Chi_Minh')::date BETWEEN ?::date AND ?::date
        SQL;

    private const NET_BY_KIND = <<<'SQL'
        SELECT to_char(coalesce(sum(CASE WHEN pay.kind = 'payment' THEN pay.amount ELSE -pay.amount END), 0),
                       'FM999999999.00')
        FROM hospital.payment pay
        JOIN hospital.invoice_allocation ia ON ia.id = pay.allocation_id
        JOIN hospital.invoice i ON i.id = ia.invoice_id
        JOIN hospital.payer p ON p.id = ia.payer_id
        WHERE (i.issued_at AT TIME ZONE 'Asia/Ho_Chi_Minh')::date BETWEEN ?::date AND ?::date
          AND p.kind = ?
        SQL;
}
