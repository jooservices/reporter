<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Exporter\Engine\Pdf;

use Dompdf\Options;
use JOOservices\Reporter\Exception\RenderException;
use Throwable;

/**
 * Renders in this process with Dompdf: the engine for a deployment that cannot run a browser service.
 * It loads the whole document into memory, so it declares a much smaller row limit than the remote
 * engine, and by default it fetches nothing: assets are read from the directory the exporter staged,
 * and reaching out to a URL has to be asked for.
 */
final readonly class DompdfPdfEngine implements PdfEngine
{
    private const MAX_ROWS = 5_000;

    public function __construct(
        private string $paperSize = 'A4',
        private string $orientation = 'portrait',
        private int $maxRows = self::MAX_ROWS,
        private DompdfFactory $factory = new DefaultDompdfFactory(),
        private bool $allowRemoteAssets = false,
    ) {
    }

    public function id(): string
    {
        return 'dompdf';
    }

    public function isRemote(): bool
    {
        return false;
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
        $root = $this->assetRoot($assets);
        $options = new Options();
        $options->setIsRemoteEnabled($this->allowRemoteAssets);
        $options->setChroot($root);
        $options->setDefaultFont('DejaVu Sans');

        try {
            $dompdf = $this->factory->create($options);
            $dompdf->setBasePath($root);
            $dompdf->setPaper($this->paperSize, $this->orientation);
            $dompdf->loadHtml($html, 'UTF-8');
            $dompdf->render();
            return (string) $dompdf->output();
        } catch (Throwable $failure) {
            throw new RenderException('This engine could not render the document.', [
                'engine' => $this->id(),
                'reason' => $failure->getMessage(),
            ], $failure);
        }
    }

    /**
     * The one directory assets may be read from: the staging directory the exporter wrote them to.
     *
     * @param array<string, string> $assets
     */
    private function assetRoot(array $assets): string
    {
        foreach ($assets as $path) {
            return dirname($path);
        }

        return sys_get_temp_dir();
    }
}
