<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Unit\Files;

use JOOservices\Reporter\Files\TemporaryFile;
use PHPUnit\Framework\TestCase;

final class TemporaryFileTest extends TestCase
{
    public function testNamesAUniqueFileInTheSystemTemporaryDirectory(): void
    {
        $first = TemporaryFile::path('reporter-test-');
        $second = TemporaryFile::path('reporter-test-');

        self::assertNotSame($first, $second, 'two exports never stage into the same file');
        self::assertSame(sys_get_temp_dir(), dirname($first));
        self::assertMatchesRegularExpression(
            '/^reporter-test-[0-9a-f]{32}\.tmp$/',
            basename($first),
            'the name carries 16 random bytes',
        );
        self::assertFileDoesNotExist($first, 'naming a file does not create it');
    }
}
