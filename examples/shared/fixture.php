<?php

declare(strict_types=1);

use JOOservices\Reporter\ExportRequest;
use JOOservices\Reporter\Format;
use JOOservices\Reporter\Report\ReportInput;

/**
 * The rows both examples export. Kept in one place so the two consumers cannot drift apart.
 *
 * @return ExportRequest
 */
return (static function (): ExportRequest {
    $rows = [
        [
            'department' => 'Cardiology',
            'people' => 18,
            'payroll' => '184500.00',
            'reviewed_at' => new DateTimeImmutable('2026-11-30T23:30:00+00:00'),
        ],
        [
            'department' => 'Paediatrics, outpatient',
            'people' => 11,
            'payroll' => '96250.50',
            'reviewed_at' => new DateTimeImmutable('2026-11-30T23:30:00+00:00'),
        ],
    ];

    return new ExportRequest(
        'department-headcount',
        ReportInput::ofRows($rows, ['period' => '2026-11']),
        Format::CSV,
    );
})();
