<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Unit;

use JOOservices\Reporter\Exception\ConfigurationException;
use JOOservices\Reporter\ExportRequest;
use JOOservices\Reporter\Format;
use JOOservices\Reporter\Report\ReportInput;
use JOOservices\Reporter\Tests\Support\HeadcountDto;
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

    public function testTravelsThroughAQueueAndComesBackTheSame(): void
    {
        $request = new ExportRequest(
            'clinic-outpatient',
            ReportInput::ofParameters([
                'period' => '2026-11',
                'department' => 7,
                'draft' => false,
                'ratio' => 1.0,
                'missing' => null,
            ]),
            Format::PDF,
            'outpatient',
            'gotenberg',
            ['locale' => 'vi_VN'],
        );

        // JSON_PRESERVE_ZERO_FRACTION is part of the contract: without it 1.0 is written as 1 and
        // the report reads an int where the caller queued a float.
        $payload = json_encode($request->toArray(), JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
        $carried = json_decode($payload, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($carried);

        /** @var array<string, mixed> $carried */
        $returned = ExportRequest::fromArray($carried);

        self::assertSame($request->toArray(), $returned->toArray());
        self::assertSame('clinic-outpatient', $returned->reportId);
        self::assertSame(Format::PDF, $returned->formatId);
        self::assertSame('outpatient', $returned->templateId);
        self::assertSame('gotenberg', $returned->engineId);
        self::assertSame(
            ['period' => '2026-11', 'department' => 7, 'draft' => false, 'ratio' => 1.0, 'missing' => null],
            $returned->input->parameters,
        );
        self::assertSame(
            'float',
            get_debug_type($returned->input->parameters['ratio']),
            'a float queued is a float read back, not the int json_encode would have written',
        );
        self::assertSame(['locale' => 'vi_VN'], $returned->options);
    }

    public function testARequestCarryingRowsCannotBeWrittenDown(): void
    {
        $request = new ExportRequest('clinic', ReportInput::ofRows([['a' => 1]]), Format::CSV);

        try {
            $request->toArray();
            self::fail('a queue message is not the place for a report\'s rows');
        } catch (ConfigurationException $failure) {
            self::assertSame(['report' => 'clinic', 'carries' => 'rows'], $failure->context());
        }
    }

    public function testARequestCarryingAnObjectCannotBeWrittenDownEither(): void
    {
        $request = new ExportRequest('clinic', ReportInput::ofObject(new HeadcountDto('2026-11', [])), Format::CSV);

        try {
            $request->toArray();
            self::fail('an object cannot be trusted to come back the same');
        } catch (ConfigurationException $failure) {
            self::assertSame(['report' => 'clinic', 'carries' => 'an object'], $failure->context());
        }
    }

    public function testRefusesAPayloadMissingTheFieldItCannotDoWithout(): void
    {
        foreach (['report', 'format'] as $field) {
            $payload = ['report' => 'clinic', 'format' => Format::CSV];
            unset($payload[$field]);

            try {
                ExportRequest::fromArray($payload);
                self::fail('a payload without a ' . $field . ' is not a request');
            } catch (ConfigurationException $failure) {
                self::assertSame(['field' => $field, 'given' => 'null'], $failure->context());
            }
        }
    }

    public function testRefusesAPayloadWhoseFieldIsOfTheWrongType(): void
    {
        try {
            ExportRequest::fromArray(['report' => 'clinic', 'format' => Format::CSV, 'template' => 12]);
            self::fail('a template is named, not numbered');
        } catch (ConfigurationException $failure) {
            self::assertSame(['field' => 'template', 'given' => 'int'], $failure->context());
        }

        try {
            ExportRequest::fromArray(['report' => 'clinic', 'format' => Format::CSV, 'parameters' => 'none']);
            self::fail('parameters are a map, not a string');
        } catch (ConfigurationException $failure) {
            self::assertSame(['field' => 'parameters', 'given' => 'string'], $failure->context());
        }
    }

    public function testRefusesAPayloadThatSmuggledSomethingThatIsNotAScalar(): void
    {
        try {
            ExportRequest::fromArray([
                'report' => 'clinic',
                'format' => Format::CSV,
                'parameters' => ['rows' => [['a' => 1]]],
            ]);
            self::fail('a queue payload carries scalars only');
        } catch (ConfigurationException $failure) {
            self::assertSame(['field' => 'parameters', 'entry' => 'rows', 'given' => 'array'], $failure->context());
        }
    }

    public function testRefusesAPayloadWhoseEntriesAreNumberedRatherThanNamed(): void
    {
        try {
            ExportRequest::fromArray([
                'report' => 'clinic',
                'format' => Format::CSV,
                'options' => ['vi_VN'],
            ]);
            self::fail('an option is named, not numbered');
        } catch (ConfigurationException $failure) {
            self::assertSame(['field' => 'options', 'entry' => 0], $failure->context());
        }
    }

    public function testAPayloadMayLeaveOutWhatHasADefault(): void
    {
        $request = ExportRequest::fromArray(['report' => 'clinic', 'format' => Format::CSV]);

        self::assertNull($request->templateId);
        self::assertNull($request->engineId);
        self::assertSame([], $request->options);
        self::assertSame([], $request->input->parameters);
    }
}
