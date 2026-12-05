<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Unit\Report;

use DateTimeImmutable;
use DateTimeZone;
use JOOservices\Reporter\Exception\ConfigurationException;
use JOOservices\Reporter\Exception\MappingException;
use JOOservices\Reporter\Report\Column;
use JOOservices\Reporter\Report\ColumnType;
use JOOservices\Reporter\Report\ReportPlan;
use JOOservices\Reporter\Report\Source\ArrayRowSourceFactory;
use PHPUnit\Framework\TestCase;

final class ReportPlanTest extends TestCase
{
    public function testExposesHeadersMetadataAndNormalizedRows(): void
    {
        $plan = new ReportPlan(
            'invoice-totals',
            [
                new Column('number', 'Invoice'),
                new Column('issued_at', 'Issued', ColumnType::Date),
                new Column('net_amount', 'Net amount', ColumnType::Decimal),
            ],
            new ArrayRowSourceFactory([]),
            new DateTimeZone('Asia/Ho_Chi_Minh'),
            ['period' => '2026-11'],
        );

        self::assertSame(['Invoice', 'Issued', 'Net amount'], $plan->headers());
        self::assertSame(['period' => '2026-11'], $plan->metadata);
        self::assertSame(
            ['INV-1', '2026-11-30', '1250.75'],
            $plan->normalizeRow([
                'number' => 'INV-1',
                'issued_at' => new DateTimeImmutable('2026-11-30T10:00:00+07:00'),
                'net_amount' => '1250.75',
            ]),
        );
    }

    public function testRefusesAPlanWithoutAReportId(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('A plan needs the id of the report it belongs to.');

        new ReportPlan('', [new Column('a', 'A')], new ArrayRowSourceFactory([]), new DateTimeZone('UTC'));
    }

    public function testRefusesAPlanWithoutColumns(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('A plan needs at least one column.');

        new ReportPlan('invoices', [], new ArrayRowSourceFactory([]), new DateTimeZone('UTC'));
    }

    public function testRefusesDuplicateColumnKeys(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('Column keys must be unique within a report.');

        new ReportPlan(
            'invoices',
            [new Column('a', 'A'), new Column('a', 'Another A')],
            new ArrayRowSourceFactory([]),
            new DateTimeZone('UTC'),
        );
    }

    public function testAMissingColumnInARowIsAMappingFailure(): void
    {
        $plan = new ReportPlan(
            'invoices',
            [new Column('number', 'Invoice'), new Column('net_amount', 'Net', ColumnType::Decimal)],
            new ArrayRowSourceFactory([]),
            new DateTimeZone('UTC'),
        );

        try {
            $plan->normalizeRow(['number' => 'INV-1']);
            self::fail('a row missing a declared column must not be exported');
        } catch (MappingException $failure) {
            self::assertSame(['report' => 'invoices', 'key' => 'net_amount'], $failure->context());
        }
    }

    public function testKeepsANullValueOfADeclaredColumn(): void
    {
        $plan = new ReportPlan(
            'invoices',
            [new Column('note', 'Note')],
            new ArrayRowSourceFactory([]),
            new DateTimeZone('UTC'),
        );

        self::assertSame([null], $plan->normalizeRow(['note' => null]));
    }
}
