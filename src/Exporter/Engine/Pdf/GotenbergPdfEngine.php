<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Exporter\Engine\Pdf;

use JOOservices\Reporter\Exception\RenderException;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use RuntimeException;
use SplFileObject;

/**
 * Renders through Gotenberg, which drives Chromium: the engine for a template whose fidelity matters,
 * because it is the same renderer a browser uses. It is a service, so the HTTP client is the
 * consumer's: this package requires none.
 */
final readonly class GotenbergPdfEngine implements PdfEngine
{
    private const MAX_ROWS = 50_000;

    public function __construct(
        private ClientInterface $client,
        private RequestFactoryInterface $requests,
        private StreamFactoryInterface $streams,
        private string $baseUrl,
        private int $maxRows = self::MAX_ROWS,
    ) {
    }

    public function id(): string
    {
        return 'gotenberg';
    }

    public function isRemote(): bool
    {
        return true;
    }

    public function maxRows(): int
    {
        return $this->maxRows;
    }

    /**
     * @param array<string, string> $assets
     */
    public function render(string $html, array $assets): string
    {
        $boundary = self::boundary();
        $body = $this->part($boundary, 'index.html', $html);

        foreach ($assets as $name => $path) {
            $body .= $this->part($boundary, basename($path), $this->read($name, $path));
        }

        // The template declares its own @page size and margins, so Chromium must use them instead of
        // the service default, which is US Letter.
        $body .= $this->field($boundary, 'preferCssPageSize', 'true');
        $body .= '--' . $boundary . "--\r\n";

        $request = $this->requests
            ->createRequest('POST', rtrim($this->baseUrl, '/') . '/forms/chromium/convert/html')
            ->withHeader('Content-Type', 'multipart/form-data; boundary=' . $boundary)
            ->withBody($this->streams->createStream($body));

        try {
            $response = $this->client->sendRequest($request);
        } catch (ClientExceptionInterface $failure) {
            throw new RenderException('The PDF renderer could not be reached.', [
                'engine' => $this->id(),
                'url' => $this->baseUrl,
                'reason' => $failure->getMessage(),
            ], $failure);
        }

        if ($response->getStatusCode() !== 200) {
            throw new RenderException('The PDF renderer refused the document.', [
                'engine' => $this->id(),
                'status' => $response->getStatusCode(),
                'reason' => substr((string) $response->getBody(), 0, 200),
            ]);
        }

        $pdf = (string) $response->getBody();

        if (!str_starts_with($pdf, '%PDF-')) {
            throw new RenderException('The PDF renderer answered with something that is not a PDF.', [
                'engine' => $this->id(),
                'bytes' => strlen($pdf),
            ]);
        }

        return $pdf;
    }

    /**
     * A multipart boundary that cannot appear inside the bundle it delimits.
     */
    public static function boundary(): string
    {
        return 'reporter-' . bin2hex(random_bytes(16));
    }

    /**
     * Reads an asset the template references, reporting a file it cannot read as a render failure.
     */
    private function read(string $name, string $path): string
    {
        try {
            $file = new SplFileObject($path, 'rb');
        } catch (RuntimeException $failure) {
            throw new RenderException('An asset the template needs could not be read.', [
                'engine' => $this->id(),
                'asset' => $name,
                'path' => $path,
            ], $failure);
        }

        $contents = '';

        while (!$file->eof()) {
            $contents .= $file->fgets();
        }

        return $contents;
    }

    /**
     * One ordinary form field of the conversion request.
     */
    private function field(string $boundary, string $name, string $value): string
    {
        return '--' . $boundary . "\r\n"
            . 'Content-Disposition: form-data; name="' . $name . "\"\r\n\r\n"
            . $value . "\r\n";
    }

    private function part(string $boundary, string $filename, string $contents): string
    {
        return '--' . $boundary . "\r\n"
            . 'Content-Disposition: form-data; name="files"; filename="' . $filename . "\"\r\n\r\n"
            . $contents . "\r\n";
    }
}
