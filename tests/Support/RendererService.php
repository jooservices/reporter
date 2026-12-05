<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Support;

use Nyholm\Psr7\Factory\Psr17Factory;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;
use Symfony\Component\HttpClient\Psr18Client;

/**
 * The renderer as the tests see it: a URL, a PSR-18 client the caller owns, and the two calls the
 * service answers. Nothing here is part of the package; it is what a consumer supplies.
 */
final class RendererService
{
    public static function url(): string
    {
        $url = getenv('REPORTER_RENDERER_URL');

        return is_string($url) && $url !== '' ? $url : 'http://127.0.0.1:13000';
    }

    public static function client(): ClientInterface
    {
        return new Psr18Client();
    }

    public static function factory(): Psr17Factory
    {
        return new Psr17Factory();
    }

    /**
     * Asks the service whether it is up, and fails with a plain reason when it is not.
     */
    public static function health(): ResponseInterface
    {
        $request = self::factory()->createRequest('GET', self::url() . '/health');

        try {
            return self::client()->sendRequest($request);
        } catch (\Psr\Http\Client\ClientExceptionInterface $failure) {
            throw new RuntimeException(
                'The PDF renderer is not reachable. Start it with tools/gotenberg up.',
                0,
                $failure,
            );
        }
    }
}
