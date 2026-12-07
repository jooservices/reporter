<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Unit\Report;

use JOOservices\Reporter\Exception\MappingException;
use JOOservices\Reporter\Report\ReportInput;
use JOOservices\Reporter\Tests\Support\HeadcountDto;
use PHPUnit\Framework\TestCase;

final class ReportInputTest extends TestCase
{
    public function testCarriesRowsAndParameters(): void
    {
        $input = ReportInput::ofRows([['a' => 1]], ['period' => '2026-11']);

        self::assertTrue($input->hasRows());
        self::assertSame([['a' => 1]], $input->rows());
        self::assertSame(['period' => '2026-11'], $input->parameters);
    }

    public function testCarriesAnObject(): void
    {
        $dto = new HeadcountDto('2026-11', []);
        $input = ReportInput::ofObject($dto);

        self::assertFalse($input->hasRows());
        self::assertSame($dto, $input->object());
        self::assertSame([], $input->parameters);
    }

    public function testAskingForRowsOnAnObjectInputIsAMappingFailure(): void
    {
        $input = ReportInput::ofObject(new HeadcountDto('2026-11', []));

        try {
            $input->rows();
            self::fail('rows() must not invent an empty report');
        } catch (MappingException $failure) {
            self::assertSame(['carries' => HeadcountDto::class], $failure->context());
        }
    }

    public function testAskingForAnObjectOnRowsInputIsAMappingFailure(): void
    {
        $input = ReportInput::ofRows([['a' => 1], ['a' => 2]]);

        try {
            $input->object();
            self::fail('object() must not invent a DTO');
        } catch (MappingException $failure) {
            self::assertSame(['carries' => '2 rows'], $failure->context());
        }
    }

    public function testCarriesOnlyItsParametersWhenAReportFetchesItsOwnRows(): void
    {
        $input = ReportInput::ofParameters(['period' => '2026-11', 'department' => 7]);

        self::assertTrue($input->isParametersOnly());
        self::assertFalse($input->hasRows());
        self::assertSame(['period' => '2026-11', 'department' => 7], $input->parameters);
    }

    public function testAnInputThatCarriesNothingSaysSoRatherThanLookingEmpty(): void
    {
        $input = ReportInput::ofParameters(['period' => '2026-11']);

        foreach (['rows', 'object'] as $shape) {
            try {
                $shape === 'rows' ? $input->rows() : $input->object();
                self::fail('an input with only parameters has no ' . $shape);
            } catch (MappingException $failure) {
                self::assertSame(['carries' => 'parameters only'], $failure->context());
            }
        }
    }

    public function testRowsAndObjectInputsKnowTheyCarryMoreThanParameters(): void
    {
        self::assertFalse(ReportInput::ofRows([])->isParametersOnly());
        self::assertFalse(ReportInput::ofObject(new HeadcountDto('2026-11', []))->isParametersOnly());
    }
}
