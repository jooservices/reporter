<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Support;

use Nyholm\Psr7\Response;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;

/**
 * The HTTP client a consumer supplies, faked: it answers whatever the test needs and records what it
 * was asked, so the engine's own behaviour can be asserted without a service.
 */
final class FakeHttpClient implements ClientInterface
{
    public ?RequestInterface $lastRequest = null;

    public function __construct(
        private readonly int $status = 200,
        private readonly string $body = '%PDF-1.7 fake',
        private readonly bool $unreachable = false,
    ) {
    }

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $this->lastRequest = $request;

        if ($this->unreachable) {
            throw new UnreachableRenderer('the renderer is not reachable');
        }

        return new Response($this->status, [], $this->body);
    }
}
