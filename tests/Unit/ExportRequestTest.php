<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Unit;

use JOOservices\Reporter\Exception\ConfigurationException;
use JOOservices\Reporter\ExportRequest;
use JOOservices\Reporter\Format;
use JOOservices\Reporter\Report\ReportInput;
use PHPUnit\Framework\TestCase;

final class ExportRequestTest extends TestCase
{
    public function testKeepsWhatItWasAskedFor(): void
    {
        $request = new ExportRequest(
            'invoice-totals',
            ReportInput::ofRows([]),
            Format::CSV,
            'plain',
            'chromium',
            ['bom' => true, 'delimiter' => ',', 'limit' => 10, 'note' => null],
        );

        self::assertSame('invoice-totals', $request->reportId);
        self::assertSame(Format::CSV, $request->formatId);
        self::assertSame('plain', $request->templateId);
        self::assertSame('chromium', $request->engineId);
        self::assertSame(['bom' => true, 'delimiter' => ',', 'limit' => 10, 'note' => null], $request->options);
    }

    public function testRefusesAnEmptyReportId(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('An export request needs a report id.');

        new ExportRequest('', ReportInput::ofRows([]), Format::CSV);
    }

    public function testRefusesAnEmptyFormatIdAndSaysWhichReportAskedForIt(): void
    {
        try {
            new ExportRequest('invoice-totals', ReportInput::ofRows([]), '');
            self::fail('an export without a format cannot be planned');
        } catch (ConfigurationException $failure) {
            self::assertSame('An export request needs a format id.', $failure->getMessage());
            self::assertSame(['report' => 'invoice-totals'], $failure->context());
        }
    }

    public function testRefusesAnOptionThatCannotBeStored(): void
    {
        try {
            new ExportRequest('invoice-totals', ReportInput::ofRows([]), Format::CSV, options: [
                'formatter' => static fn (string $value): string => $value,
            ]);
            self::fail('a closure must not be accepted as an option');
        } catch (ConfigurationException $failure) {
            self::assertSame(
                ['report' => 'invoice-totals', 'option' => 'formatter', 'given' => 'Closure'],
                $failure->context(),
            );
        }
    }
}
