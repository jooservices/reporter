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

    public function testRecordsTheTemplateAndEngineTheRequestAskedForWithoutLosingItsMetadata(): void
    {
        $plan = new ReportPlan(
            'invoices',
            [new Column('a', 'A')],
            new ArrayRowSourceFactory([]),
            new DateTimeZone('UTC'),
            ['period' => '2026-11'],
        );

        $selected = $plan->selecting('branded', 'chromium');

        self::assertNotSame($plan, $selected, 'the plan is immutable, so a copy is returned');
        self::assertSame(
            ['period' => '2026-11', 'template' => 'branded', 'engine' => 'chromium'],
            $selected->metadata,
        );
        self::assertSame(['period' => '2026-11'], $plan->metadata, 'the original is untouched');
        self::assertSame($plan, $plan->selecting(null, null), 'nothing to record, nothing copied');
        self::assertSame(
            ['period' => '2026-11', 'template' => 'branded'],
            $plan->selecting('branded', null)->metadata,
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
        try {
            new ReportPlan('invoices', [], new ArrayRowSourceFactory([]), new DateTimeZone('UTC'));
            self::fail('a report with no column has nothing to export');
        } catch (ConfigurationException $failure) {
            self::assertSame('A plan needs at least one column.', $failure->getMessage());
            self::assertSame(['report' => 'invoices'], $failure->context());
        }
    }

    public function testRefusesDuplicateColumnKeysAndNamesThem(): void
    {
        try {
            new ReportPlan(
                'invoices',
                [new Column('a', 'A'), new Column('a', 'Another A'), new Column('b', 'B'), new Column('b', 'B2')],
                new ArrayRowSourceFactory([]),
                new DateTimeZone('UTC'),
            );
            self::fail('two columns cannot share a key');
        } catch (ConfigurationException $failure) {
            self::assertSame('Column keys must be unique within a report.', $failure->getMessage());
            self::assertSame(['report' => 'invoices', 'keys' => 'a, b'], $failure->context());
        }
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

    public function testAReportThatNamesNoTimezoneIsPlacedInTheApplicationsOne(): void
    {
        $plan = new ReportPlan('simple', [new Column('a', 'A')], new ArrayRowSourceFactory([]));
        $placed = $plan->inTimezone(new DateTimeZone('Asia/Ho_Chi_Minh'));

        self::assertSame('Asia/Ho_Chi_Minh', $placed->timezone()->getName());
    }

    public function testAReportThatNamesItsOwnTimezoneKeepsIt(): void
    {
        $plan = new ReportPlan(
            'simple',
            [new Column('a', 'A')],
            new ArrayRowSourceFactory([]),
            new DateTimeZone('Europe/Berlin'),
        );

        self::assertSame(
            'Europe/Berlin',
            $plan->inTimezone(new DateTimeZone('Asia/Ho_Chi_Minh'))->timezone()->getName(),
            'an application default never overrides a report that decided for itself',
        );
    }

    public function testAPlanUsedWithoutATimezoneSaysSoInsteadOfGuessing(): void
    {
        $plan = new ReportPlan('simple', [new Column('a', 'A')], new ArrayRowSourceFactory([]));

        try {
            $plan->timezone();
            self::fail('a plan with no timezone cannot render a moment');
        } catch (ConfigurationException $failure) {
            self::assertSame(['report' => 'simple'], $failure->context());
        }
    }
}
