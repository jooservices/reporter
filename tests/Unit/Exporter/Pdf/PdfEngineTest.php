<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Unit\Exporter\Pdf;

use JOOservices\Reporter\Exception\ConfigurationException;
use JOOservices\Reporter\Exception\RenderException;
use JOOservices\Reporter\Exporter\Engine\Pdf\DompdfPdfEngine;
use JOOservices\Reporter\Exporter\Engine\Pdf\GotenbergPdfEngine;
use JOOservices\Reporter\Exporter\Engine\Pdf\PdfEngineRegistry;
use JOOservices\Reporter\Tests\Support\FakeHttpClient;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\TestCase;

final class PdfEngineTest extends TestCase
{
    public function testTheRemoteEngineSendsTheDocumentAndItsAssetsAsOneBundle(): void
    {
        $client = new FakeHttpClient();
        $engine = $this->gotenberg($client);
        $logo = dirname(__DIR__, 3) . '/Fixtures/brand/hospital-logo.png';

        $pdf = $engine->render('<p>Nội tổng hợp</p>', ['hospital-logo.png' => $logo]);

        self::assertSame('gotenberg', $engine->id());
        self::assertTrue($engine->isRemote());
        self::assertSame(50_000, $engine->maxRows());
        self::assertSame('%PDF-1.7 fake', $pdf);
        self::assertNotNull($client->lastRequest);
        self::assertSame('POST', $client->lastRequest->getMethod());
        self::assertSame(
            'http://renderer.invalid/forms/chromium/convert/html',
            (string) $client->lastRequest->getUri(),
        );


        $body = (string) $client->lastRequest->getBody();
        $boundary = (string) preg_replace('/^--([^\r]+)\r\n.*$/s', '$1', $body);

        self::assertNotSame('', $boundary);
        self::assertStringContainsString(
            "--{$boundary}\r\nContent-Disposition: form-data; name=\"files\"; filename=\"index.html\"\r\n\r\n"
            . "<p>Nội tổng hợp</p>\r\n",
            $body,
            'the document is one multipart part, exactly as the service expects it',
        );
        self::assertStringContainsString(
            "--{$boundary}\r\nContent-Disposition: form-data; name=\"files\"; filename=\"hospital-logo.png\""
            . "\r\n\r\n" . (string) file_get_contents($logo) . "\r\n",
            $body,
            'and so is every asset, byte for byte',
        );
        self::assertStringContainsString(
            "--{$boundary}\r\nContent-Disposition: form-data; name=\"preferCssPageSize\"\r\n\r\ntrue\r\n",
            $body,
            'the template owns the page size, so Chromium is told to use it instead of US Letter',
        );
        self::assertStringEndsWith(
            "Content-Disposition: form-data; name=\"preferCssPageSize\"\r\n\r\ntrue\r\n--{$boundary}--\r\n",
            $body,
            'the field is the last part and the bundle is closed',
        );
    }

    public function testABaseUrlWithATrailingSlashDoesNotProduceADoubleSlash(): void
    {
        $client = new FakeHttpClient();

        $this->gotenberg($client, 'http://renderer.invalid/')->render('<p>x</p>', []);

        self::assertNotNull($client->lastRequest);
        self::assertSame(
            'http://renderer.invalid/forms/chromium/convert/html',
            (string) $client->lastRequest->getUri(),
        );
    }

    public function testTheRemoteEngineReportsAnAssetItCannotRead(): void
    {
        try {
            $this->gotenberg(new FakeHttpClient())->render('<p>x</p>', ['logo' => '/nonexistent/logo.png']);
            self::fail('an asset that cannot be read must stop the render');
        } catch (RenderException $failure) {
            self::assertSame('An asset the template needs could not be read.', $failure->getMessage());
            self::assertSame(
                ['engine' => 'gotenberg', 'asset' => 'logo', 'path' => '/nonexistent/logo.png'],
                $failure->context(),
            );
        }
    }

    public function testTheRemoteEngineReportsAServiceItCannotReach(): void
    {
        try {
            $this->gotenberg(new FakeHttpClient(unreachable: true))->render('<p>x</p>', []);
            self::fail('an unreachable renderer must be reported, not retried silently');
        } catch (RenderException $failure) {
            self::assertSame('The PDF renderer could not be reached.', $failure->getMessage());
            self::assertSame(
                [
                    'engine' => 'gotenberg',
                    'url' => 'http://renderer.invalid',
                    'reason' => 'the renderer is not reachable',
                ],
                $failure->context(),
            );
        }
    }

    public function testTheRemoteEngineReportsARefusedDocument(): void
    {
        try {
            $this->gotenberg(new FakeHttpClient(400, 'invalid form data'))->render('<p>x</p>', []);
            self::fail('a refused document must not look like a PDF');
        } catch (RenderException $failure) {
            self::assertSame('The PDF renderer refused the document.', $failure->getMessage());
            self::assertSame(
                ['engine' => 'gotenberg', 'status' => 400, 'reason' => 'invalid form data'],
                $failure->context(),
            );
        }
    }

    public function testTheRemoteEngineKeepsTheRefusalShortEnoughToLog(): void
    {
        $long = str_repeat('x', 500);

        try {
            $this->gotenberg(new FakeHttpClient(500, $long))->render('<p>x</p>', []);
            self::fail('a refused document must not look like a PDF');
        } catch (RenderException $failure) {
            self::assertSame(200, strlen((string) $failure->context()['reason']), 'the reason is truncated');
        }
    }

    public function testTheRemoteEngineRefusesAnAnswerThatIsNotAPdf(): void
    {
        try {
            $this->gotenberg(new FakeHttpClient(200, '<html>not a pdf</html>'))->render('<p>x</p>', []);
            self::fail('a renderer that answers with a page is not producing a PDF');
        } catch (RenderException $failure) {
            self::assertSame(
                ['engine' => 'gotenberg', 'bytes' => 22],
                $failure->context(),
            );
        }
    }

    public function testTheInProcessEngineRendersWithRemoteFetchingOffAndAssetsChrooted(): void
    {
        $logo = dirname(__DIR__, 3) . '/Fixtures/brand/hospital-logo.png';
        $inspecting = new class implements \JOOservices\Reporter\Exporter\Engine\Pdf\DompdfFactory {
            public ?\Dompdf\Options $options = null;

            public function create(\Dompdf\Options $options): \Dompdf\Dompdf
            {
                $this->options = $options;

                return new \Dompdf\Dompdf($options);
            }
        };

        (new DompdfPdfEngine(factory: $inspecting))->render('<p>x</p>', ['hospital-logo.png' => $logo]);

        self::assertNotNull($inspecting->options);
        self::assertFalse(
            $inspecting->options->getIsRemoteEnabled(),
            'by default a template cannot fetch a remote file',
        );
        self::assertSame(
            [dirname($logo)],
            $inspecting->options->getChroot(),
            'and it may only read the directory its assets were staged in',
        );
        self::assertSame('DejaVu Sans', $inspecting->options->getDefaultFont());
    }

    public function testFetchingARemoteAssetHasToBeAskedFor(): void
    {
        $inspecting = new class implements \JOOservices\Reporter\Exporter\Engine\Pdf\DompdfFactory {
            public ?\Dompdf\Options $options = null;

            public function create(\Dompdf\Options $options): \Dompdf\Dompdf
            {
                $this->options = $options;

                return new \Dompdf\Dompdf($options);
            }
        };

        (new DompdfPdfEngine(factory: $inspecting, allowRemoteAssets: true))->render('<p>x</p>', []);

        self::assertNotNull($inspecting->options);
        self::assertTrue(
            $inspecting->options->getIsRemoteEnabled(),
            'a consumer that needs a remote asset can allow it, and only then',
        );
    }

    public function testABoundaryCannotAppearInsideTheBundleItDelimits(): void
    {
        $first = GotenbergPdfEngine::boundary();
        $second = GotenbergPdfEngine::boundary();

        self::assertNotSame($first, $second, 'every bundle gets its own boundary');
        self::assertMatchesRegularExpression('/^reporter-[0-9a-f]{32}$/', $first, '16 random bytes');
    }

    public function testTheInProcessEngineRendersAndNamesItsLimits(): void
    {
        $engine = new DompdfPdfEngine();

        self::assertSame('dompdf', $engine->id());
        self::assertFalse($engine->isRemote());
        self::assertSame(5_000, $engine->maxRows());

        $pdf = $engine->render('<p>Khoa Nội tổng hợp</p>', []);

        self::assertStringStartsWith('%PDF-', $pdf);
    }

    public function testTheInProcessEnginePutsTheDocumentOnThePaperItWasGiven(): void
    {
        $portrait = (new DompdfPdfEngine())->render('<p>x</p>', []);
        $landscape = (new DompdfPdfEngine('A4', 'landscape'))->render('<p>x</p>', []);

        self::assertSame(
            '0.000 0.000 595.280 841.890',
            $this->mediaBox($portrait),
            'A4 portrait is 595 by 842 points',
        );
        self::assertSame(
            '0.000 0.000 841.890 595.280',
            $this->mediaBox($landscape),
            'and the orientation turns it',
        );
    }

    public function testTheInProcessEngineReportsADocumentItCannotRender(): void
    {
        $failing = new class implements \JOOservices\Reporter\Exporter\Engine\Pdf\DompdfFactory {
            public function create(\Dompdf\Options $options): \Dompdf\Dompdf
            {
                throw new \RuntimeException('the renderer ran out of memory');
            }
        };

        try {
            (new DompdfPdfEngine(factory: $failing))->render('<p>x</p>', []);
            self::fail('a renderer that cannot start must be reported as a render failure');
        } catch (RenderException $failure) {
            self::assertSame('This engine could not render the document.', $failure->getMessage());
            self::assertSame(
                ['engine' => 'dompdf', 'reason' => 'the renderer ran out of memory'],
                $failure->context(),
            );
        }
    }

    public function testTheInProcessEngineReadsAssetsFromTheDirectoryTheyWereStagedIn(): void
    {
        $logo = dirname(__DIR__, 3) . '/Fixtures/brand/hospital-logo.png';
        $html = '<p>Khoa</p><img src="hospital-logo.png" style="height:20px">';

        $withAsset = (new DompdfPdfEngine())->render($html, ['hospital-logo.png' => $logo]);
        $withoutAsset = (new DompdfPdfEngine())->render($html, []);

        self::assertStringStartsWith('%PDF-', $withAsset);
        self::assertGreaterThan(
            strlen($withoutAsset),
            strlen($withAsset),
            'the asset directory is what lets the engine embed the image',
        );
    }

    public function testTheRegistryResolvesByIdAndFallsBackToTheFirstRegistered(): void
    {
        $remote = $this->gotenberg(new FakeHttpClient());
        $local = new DompdfPdfEngine();
        $registry = new PdfEngineRegistry([$remote, $local]);

        self::assertSame(['gotenberg', 'dompdf'], $registry->ids());
        self::assertSame($local, $registry->get('dompdf'));
        self::assertSame($remote, $registry->resolve(null), 'the first registered engine is the default');
        self::assertSame($local, $registry->resolve('dompdf'));
    }

    public function testTheRegistryRefusesDuplicatesAndAnEmptySelection(): void
    {
        $registry = new PdfEngineRegistry([new DompdfPdfEngine()]);

        try {
            $registry->register(new DompdfPdfEngine());
            self::fail('two engines cannot share an id');
        } catch (ConfigurationException $failure) {
            self::assertSame(['engine' => 'dompdf'], $failure->context());
        }

        try {
            $registry->get('chromium');
            self::fail('an unregistered engine must not resolve');
        } catch (ConfigurationException $failure) {
            self::assertSame(['engine' => 'chromium', 'registered' => 'dompdf'], $failure->context());
        }

        try {
            (new PdfEngineRegistry())->resolve(null);
            self::fail('a PDF export needs at least one engine');
        } catch (ConfigurationException $failure) {
            self::assertSame('No PDF engine is registered.', $failure->getMessage());
        }
    }

    private function mediaBox(string $pdf): string
    {
        $matched = preg_match('/MediaBox \[([^\]]+)\]/', $pdf, $box);

        self::assertSame(1, $matched, 'every PDF states its page size');

        return $box[1];
    }

    private function gotenberg(FakeHttpClient $client, string $baseUrl = 'http://renderer.invalid'): GotenbergPdfEngine
    {
        $factory = new Psr17Factory();

        return new GotenbergPdfEngine($client, $factory, $factory, $baseUrl);
    }
}
