<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Unit\Exporter\Csv;

use JOOservices\Reporter\Exception\ConfigurationException;
use JOOservices\Reporter\Exporter\Format\Csv\CsvOptions;
use PHPUnit\Framework\TestCase;

final class CsvOptionsTest extends TestCase
{
    public function testDefaultsFollowRfc4180WithoutAByteOrderMark(): void
    {
        $options = new CsvOptions();

        self::assertSame(',', $options->delimiter);
        self::assertSame('"', $options->enclosure);
        self::assertSame("\r\n", $options->lineEnding);
        self::assertFalse($options->byteOrderMark);
        self::assertTrue($options->sanitizeFormulas);
    }

    public function testAcceptsASemicolonDelimiterAndLineFeedEndings(): void
    {
        $options = new CsvOptions(';', "'", "\n", true, false);

        self::assertSame(';', $options->delimiter);
        self::assertSame("'", $options->enclosure);
        self::assertSame("\n", $options->lineEnding);
        self::assertTrue($options->byteOrderMark);
        self::assertFalse($options->sanitizeFormulas);
    }

    public function testRefusesADelimiterThatIsNotOneByte(): void
    {
        try {
            new CsvOptions('||');
            self::fail('a two byte delimiter is not a CSV delimiter');
        } catch (ConfigurationException $failure) {
            self::assertSame('A CSV delimiter is exactly one byte.', $failure->getMessage());
            self::assertSame(['delimiter' => '||'], $failure->context());
        }
    }

    public function testRefusesAnEnclosureThatIsNotOneByte(): void
    {
        try {
            new CsvOptions(',', '');
            self::fail('an empty enclosure is not a CSV enclosure');
        } catch (ConfigurationException $failure) {
            self::assertSame('A CSV enclosure is exactly one byte.', $failure->getMessage());
            self::assertSame(['enclosure' => ''], $failure->context());
        }
    }

    public function testRefusesAnUnknownLineEnding(): void
    {
        try {
            new CsvOptions(',', '"', "\r");
            self::fail('a lone carriage return is not a CSV line ending');
        } catch (ConfigurationException $failure) {
            self::assertSame(['lineEnding' => '0d'], $failure->context());
        }
    }
}
