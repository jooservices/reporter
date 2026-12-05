<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Support;

use DateTimeZone;
use JOOservices\Reporter\Exception\MappingException;
use JOOservices\Reporter\Report\Column;
use JOOservices\Reporter\Report\ColumnType;
use JOOservices\Reporter\Report\ReportDefinition;
use JOOservices\Reporter\Report\ReportInput;
use JOOservices\Reporter\Report\ReportPlan;
use JOOservices\Reporter\Report\Source\ArrayRowSourceFactory;

/**
 * A second application report, mapping a DTO into rows. It shares the export pipeline with the
 * array-backed report and the pipeline is not edited for either of them.
 */
final readonly class HeadcountReport implements ReportDefinition
{
    public function id(): string
    {
        return 'headcount';
    }

    public function plan(ReportInput $input): ReportPlan
    {
        $dto = $input->object();

        if (!$dto instanceof HeadcountDto) {
            throw new MappingException('The headcount report needs a HeadcountDto.', [
                'given' => $dto::class,
            ]);
        }

        $rows = [];

        foreach ($dto->departments as $department) {
            $rows[] = ['department' => $department['department'], 'people' => $department['people']];
        }

        return new ReportPlan(
            $this->id(),
            [
                new Column('department', 'Department', ColumnType::Text, 'upper'),
                new Column('people', 'People', ColumnType::Integer),
            ],
            new ArrayRowSourceFactory($rows),
            new DateTimeZone('UTC'),
            ['period' => $dto->period],
        );
    }
}
