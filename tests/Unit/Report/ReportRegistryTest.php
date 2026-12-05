<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Unit\Report;

use JOOservices\Reporter\Exception\ConfigurationException;
use JOOservices\Reporter\Report\ReportInput;
use JOOservices\Reporter\Report\ReportPlan;
use JOOservices\Reporter\Report\ReportDefinition;
use JOOservices\Reporter\Report\ReportRegistry;
use JOOservices\Reporter\Tests\Support\HeadcountReport;
use JOOservices\Reporter\Tests\Support\InvoiceTotalsReport;
use LogicException;
use PHPUnit\Framework\TestCase;

final class ReportRegistryTest extends TestCase
{
    public function testResolvesEveryRegisteredReportById(): void
    {
        $registry = new ReportRegistry([new InvoiceTotalsReport(), new HeadcountReport()]);

        self::assertSame(['invoice-totals', 'headcount'], $registry->ids());
        self::assertInstanceOf(InvoiceTotalsReport::class, $registry->get('invoice-totals'));
        self::assertInstanceOf(HeadcountReport::class, $registry->get('headcount'));
    }

    public function testRefusesAnEmptyId(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('A report definition needs a non-empty id.');

        (new ReportRegistry())->register($this->reportWithoutId());
    }

    public function testRefusesTwoReportsUnderTheSameId(): void
    {
        $registry = new ReportRegistry([new InvoiceTotalsReport()]);

        try {
            $registry->register(new InvoiceTotalsReport());
            self::fail('two reports cannot share an id');
        } catch (ConfigurationException $failure) {
            self::assertSame('A report with this id is already registered.', $failure->getMessage());
            self::assertSame(['report' => 'invoice-totals'], $failure->context());
        }
    }

    public function testAnUnknownIdNamesWhatIsRegistered(): void
    {
        $registry = new ReportRegistry([new InvoiceTotalsReport()]);

        try {
            $registry->get('payroll');
            self::fail('an unregistered report must not resolve');
        } catch (ConfigurationException $failure) {
            self::assertSame(['report' => 'payroll', 'registered' => 'invoice-totals'], $failure->context());
        }
    }

    private function reportWithoutId(): ReportDefinition
    {
        return new class implements ReportDefinition {
            public function id(): string
            {
                return '';
            }

            public function plan(ReportInput $input): ReportPlan
            {
                throw new LogicException('a report without an id is never planned');
            }
        };
    }
}
