<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Unit\Exception;

use JOOservices\Reporter\Exception\ConfigurationException;
use JOOservices\Reporter\Exception\Context;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ContextTest extends TestCase
{
    public function testKeepsScalarsAndNull(): void
    {
        self::assertSame(
            ['report' => 'invoices', 'rows' => 7, 'ratio' => 0.5, 'done' => true, 'missing' => null],
            Context::redact(['report' => 'invoices', 'rows' => 7, 'ratio' => 0.5, 'done' => true, 'missing' => null]),
        );
    }

    #[DataProvider('secretKeys')]
    public function testMasksSecretLookingKeys(string $key): void
    {
        self::assertSame([$key => '[redacted]'], Context::redact([$key => 'swordfish']));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function secretKeys(): iterable
    {
        yield 'password' => ['password'];
        yield 'api key' => ['api_key'];
        yield 'token' => ['refresh-token'];
        yield 'authorization header' => ['Authorization'];
        yield 'credential' => ['credential'];
        yield 'secret' => ['client_secret'];
    }

    public function testMasksASecretKeyWhateverItHolds(): void
    {
        self::assertSame(
            ['token' => '[redacted]', 'password' => '[redacted]'],
            Context::redact(['token' => ['nested' => 'value'], 'password' => null]),
        );
    }

    public function testReducesStructuresToTheirType(): void
    {
        self::assertSame(
            ['row' => '[array]', 'source' => '[JOOservices\Reporter\Exception\ConfigurationException]'],
            Context::redact(['row' => ['a' => 1], 'source' => new ConfigurationException('x')]),
        );
    }

    public function testFailureExposesItsRedactedContextAndPreviousError(): void
    {
        $previous = new RuntimeException('underlying');
        $failure = new ConfigurationException('No.', ['token' => 'abc', 'format' => 'csv'], $previous);

        self::assertSame(['token' => '[redacted]', 'format' => 'csv'], $failure->context());
        self::assertSame($previous, $failure->getPrevious());
        self::assertSame('No.', $failure->getMessage());
    }
}
