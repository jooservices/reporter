<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Unit\Formatter;

use JOOservices\Reporter\Exception\ConfigurationException;
use JOOservices\Reporter\Formatter\FormatterRegistry;
use JOOservices\Reporter\Tests\Support\UpperCaseFormatter;
use PHPUnit\Framework\TestCase;

final class FormatterRegistryTest extends TestCase
{
    public function testResolvesARegisteredFormatter(): void
    {
        $registry = new FormatterRegistry(['upper' => new UpperCaseFormatter()]);

        self::assertTrue($registry->has('upper'));
        self::assertFalse($registry->has('lower'));
        self::assertSame('CARDIOLOGY', $registry->get('upper')->format('Cardiology'));
        self::assertSame('YES', $registry->get('upper')->format(true));
        self::assertSame('NO', $registry->get('upper')->format(false));
        self::assertSame('7', $registry->get('upper')->format(7));
    }

    public function testRefusesAnEmptyId(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('A formatter needs a non-empty id.');

        (new FormatterRegistry())->register('', new UpperCaseFormatter());
    }

    public function testRefusesTwoFormattersUnderTheSameId(): void
    {
        $registry = new FormatterRegistry(['upper' => new UpperCaseFormatter()]);

        try {
            $registry->register('upper', new UpperCaseFormatter());
            self::fail('two formatters cannot share an id');
        } catch (ConfigurationException $failure) {
            self::assertSame('A formatter with this id is already registered.', $failure->getMessage());
            self::assertSame(['formatter' => 'upper'], $failure->context());
        }
    }

    public function testAnUnknownIdIsAConfigurationFailure(): void
    {
        try {
            (new FormatterRegistry())->get('money');
            self::fail('an unregistered formatter must not resolve');
        } catch (ConfigurationException $failure) {
            self::assertSame(['formatter' => 'money'], $failure->context());
        }
    }

    public function testListsTheIdsItHolds(): void
    {
        $registry = new FormatterRegistry(['amount' => new UpperCaseFormatter()]);
        $registry->register('plain', new UpperCaseFormatter());

        self::assertSame(['amount', 'plain'], $registry->ids());
        self::assertSame([], (new FormatterRegistry())->ids(), 'an empty registry lists nothing');
    }
}
