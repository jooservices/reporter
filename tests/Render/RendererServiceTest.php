<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Render;

use JOOservices\Reporter\Tests\Support\Languages;
use JOOservices\Reporter\Tests\Support\RendererService;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\TestCase;
use Psr\Http\Client\ClientExceptionInterface;
use RuntimeException;
use Symfony\Component\HttpClient\Psr18Client;

/**
 * The PDF renderer is a service, not a library. These tests prove the service this repository
 * provisions is up, renders a bundle with the fonts the templates declare, and fails plainly when it
 * is not there - so no later test can pass while the renderer is missing.
 */
final class RendererServiceTest extends TestCase
{
    public function testTheServiceReportsItselfUpWithChromiumReady(): void
    {
        $response = RendererService::health();
        $body = (string) $response->getBody();

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('"status":"up"', $body);
        self::assertStringContainsString('chromium', $body);
    }

    public function testRendersTheSampleBundleIntoAPdfThatCarriesItsText(): void
    {
        $factory = new Psr17Factory();
        $boundary = 'reporter' . bin2hex(random_bytes(8));
        $directory = dirname(__DIR__) . '/Fixtures/render';
        $parts = '';

        foreach (['index.html' => 'sample.html', 'logo.png' => 'logo.png'] as $sent => $file) {
            $parts .= "--{$boundary}\r\n"
                . "Content-Disposition: form-data; name=\"files\"; filename=\"{$sent}\"\r\n\r\n"
                . (string) file_get_contents($directory . '/' . $file) . "\r\n";
        }

        $parts .= "--{$boundary}--\r\n";

        $request = $factory->createRequest('POST', RendererService::url() . '/forms/chromium/convert/html')
            ->withHeader('Content-Type', 'multipart/form-data; boundary=' . $boundary)
            ->withBody($factory->createStream($parts));

        $response = RendererService::client()->sendRequest($request);
        $pdf = (string) $response->getBody();

        self::assertSame(200, $response->getStatusCode(), 'the renderer accepted the bundle');
        self::assertStringStartsWith('%PDF-', $pdf, 'and answered with a PDF');
        self::assertGreaterThan(10_000, strlen($pdf), 'a PDF carrying an image is not a stub');

        $path = sys_get_temp_dir() . '/reporter-render-' . bin2hex(random_bytes(6)) . '.pdf';
        file_put_contents($path, $pdf);
        $text = $this->extractText($path);
        unlink($path);

        self::assertStringContainsString('Báo cáo khám ngoại trú', $text, 'Vietnamese diacritics survived');

        foreach (Languages::rows() as $tag => $row) {
            self::assertStringContainsString(
                $row['department'],
                $text,
                $tag . ': the renderer lost this script, which means a font is missing',
            );
        }
    }

    public function testSaysSoPlainlyWhenTheServiceIsNotThere(): void
    {
        $factory = new Psr17Factory();
        $request = $factory->createRequest('GET', 'http://127.0.0.1:1/health');

        try {
            (new Psr18Client())->sendRequest($request);
            self::fail('a closed port cannot answer');
        } catch (ClientExceptionInterface $failure) {
            self::assertNotSame('', $failure->getMessage());
        }

        $previous = getenv('REPORTER_RENDERER_URL');
        putenv('REPORTER_RENDERER_URL=http://127.0.0.1:1');

        try {
            RendererService::health();
            self::fail('an unreachable renderer must not look healthy');
        } catch (RuntimeException $failure) {
            self::assertSame(
                'The PDF renderer is not reachable. Start it with tools/gotenberg up.',
                $failure->getMessage(),
            );
        } finally {
            $restore = is_string($previous) && $previous !== ''
                ? 'REPORTER_RENDERER_URL=' . $previous
                : 'REPORTER_RENDERER_URL';
            putenv($restore);
        }
    }

    private function extractText(string $path): string
    {
        $output = [];
        $status = 0;
        exec(sprintf('pdftotext -enc UTF-8 %s - 2>/dev/null', escapeshellarg($path)), $output, $status);

        if ($status !== 0) {
            self::markTestSkipped('pdftotext is not installed on this machine');
        }

        return implode("\n", $output);
    }
}
