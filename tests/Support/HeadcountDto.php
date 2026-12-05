<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Support;

/**
 * An application DTO: an object a report reads instead of pre-built rows.
 */
final readonly class HeadcountDto
{
    /**
     * @param list<array{department: string, people: int}> $departments
     */
    public function __construct(public string $period, public array $departments)
    {
    }
}
