<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Unit\Report;

use DateTime;
use DateTimeImmutable;
use DateTimeZone;
use JOOservices\Reporter\Exception\MappingException;
use JOOservices\Reporter\Report\ColumnType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ColumnTypeTest extends TestCase
{
    private DateTimeZone $saigon;

    protected function setUp(): void
    {
        $this->saigon = new DateTimeZone('Asia/Ho_Chi_Minh');
    }

    #[DataProvider('acceptedValues')]
    public function testAcceptsAValueItsTypeCanRepresent(
        ColumnType $type,
        mixed $value,
        string|int|bool|null $expected,
    ): void {
        self::assertSame($expected, $type->normalize($value, 'column', $this->saigon));
    }

    /**
     * @return iterable<string, array{ColumnType, mixed, string|int|bool|null}>
     */
    public static function acceptedValues(): iterable
    {
        yield 'text from string' => [ColumnType::Text, 'Clinic A', 'Clinic A'];
        yield 'text from int' => [ColumnType::Text, 12, '12'];
        yield 'text from float' => [ColumnType::Text, 1.5, '1.5'];
        yield 'integer' => [ColumnType::Integer, 42, 42];
        yield 'integer from digits' => [ColumnType::Integer, '-42', -42];
        yield 'decimal string' => [ColumnType::Decimal, '1250.75', '1250.75'];
        yield 'decimal from int' => [ColumnType::Decimal, 1250, '1250'];
        yield 'boolean' => [ColumnType::Boolean, false, false];
        yield 'null stays null' => [ColumnType::Integer, null, null];
    }

    public function testRendersADateInThePlansTimezone(): void
    {
        $utcMidnight = new DateTimeImmutable('2026-12-06T00:30:00+00:00');

        self::assertSame('2026-12-06', ColumnType::Date->normalize($utcMidnight, 'issued_at', $this->saigon));
        self::assertSame(
            '2026-12-06 07:30:00+07:00',
            ColumnType::DateTime->normalize($utcMidnight, 'issued_at', $this->saigon),
        );
    }

    public function testAcceptsAMutableDateTime(): void
    {
        self::assertSame(
            '2026-01-31',
            ColumnType::Date->normalize(new DateTime('2026-01-31T12:00:00+07:00'), 'day', $this->saigon),
        );
    }

    #[DataProvider('rejectedValues')]
    public function testRefusesAValueItsTypeCannotRepresent(ColumnType $type, mixed $value, string $expected): void
    {
        $this->expectException(MappingException::class);
        $this->expectExceptionMessage($expected);

        $type->normalize($value, 'column', $this->saigon);
    }

    /**
     * @return iterable<string, array{ColumnType, mixed, string}>
     */
    public static function rejectedValues(): iterable
    {
        yield 'text from array' => [ColumnType::Text, ['a'], 'a string, an integer or a float'];
        yield 'integer from words' => [ColumnType::Integer, '12a', 'an integer or a string of digits'];
        yield 'integer with a prefix' => [ColumnType::Integer, 'x12', 'an integer or a string of digits'];
        yield 'decimal with a prefix' => [ColumnType::Decimal, 'x1250.75', 'never a float'];
        yield 'decimal with a suffix' => [ColumnType::Decimal, '1250.75đ', 'never a float'];
        yield 'integer from float' => [ColumnType::Integer, 1.5, 'an integer or a string of digits'];
        yield 'decimal from float' => [ColumnType::Decimal, 1250.75, 'never a float'];
        yield 'decimal from words' => [ColumnType::Decimal, '1,250.75', 'never a float'];
        yield 'boolean from int' => [ColumnType::Boolean, 1, 'a boolean'];
        yield 'date from string' => [ColumnType::Date, '2026-12-06', 'a DateTimeInterface instance'];
    }

    public function testAFailureNamesTheColumnAndWhatItReceived(): void
    {
        try {
            ColumnType::Decimal->normalize(1.5, 'net_amount', $this->saigon);
            self::fail('a float must not be accepted by a decimal column');
        } catch (MappingException $failure) {
            self::assertSame(
                ['column' => 'net_amount', 'type' => 'decimal', 'given' => 'float'],
                $failure->context(),
            );
        }
    }
}
