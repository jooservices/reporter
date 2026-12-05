<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Unit\Report;

use JOOservices\Reporter\Exception\ConfigurationException;
use JOOservices\Reporter\Report\Column;
use JOOservices\Reporter\Report\ColumnType;
use PHPUnit\Framework\TestCase;

final class ColumnTest extends TestCase
{
    public function testKeepsWhatItWasDeclaredWith(): void
    {
        $column = new Column('net_amount', 'Net amount', ColumnType::Decimal, 'money');

        self::assertSame('net_amount', $column->key);
        self::assertSame('Net amount', $column->header);
        self::assertSame(ColumnType::Decimal, $column->type);
        self::assertSame('money', $column->formatterId);
    }

    public function testDefaultsToTextWithoutAFormatter(): void
    {
        $column = new Column('name', 'Name');

        self::assertSame(ColumnType::Text, $column->type);
        self::assertNull($column->formatterId);
    }

    public function testRefusesAnEmptyKey(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('A column key cannot be empty.');

        new Column('', 'Name');
    }

    public function testRefusesAnEmptyHeader(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('A column header cannot be empty.');

        new Column('name', '');
    }

    public function testRefusesAnEmptyFormatterId(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('A column formatter id cannot be empty.');

        new Column('name', 'Name', ColumnType::Text, '');
    }
}
