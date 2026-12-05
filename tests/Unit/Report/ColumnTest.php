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

    public function testRefusesAnEmptyKeyAndSaysWhichColumnItWas(): void
    {
        try {
            new Column('', 'Name');
            self::fail('a column without a key cannot be exported');
        } catch (ConfigurationException $failure) {
            self::assertSame('A column key cannot be empty.', $failure->getMessage());
            self::assertSame(['header' => 'Name'], $failure->context());
        }
    }

    public function testRefusesAnEmptyHeaderAndSaysWhichColumnItWas(): void
    {
        try {
            new Column('name', '');
            self::fail('a column without a header cannot be exported');
        } catch (ConfigurationException $failure) {
            self::assertSame('A column header cannot be empty.', $failure->getMessage());
            self::assertSame(['key' => 'name'], $failure->context());
        }
    }

    public function testRefusesAnEmptyFormatterIdAndSaysWhichColumnItWas(): void
    {
        try {
            new Column('name', 'Name', ColumnType::Text, '');
            self::fail('a column cannot name an empty formatter');
        } catch (ConfigurationException $failure) {
            self::assertSame('A column formatter id cannot be empty.', $failure->getMessage());
            self::assertSame(['key' => 'name'], $failure->context());
        }
    }
}
