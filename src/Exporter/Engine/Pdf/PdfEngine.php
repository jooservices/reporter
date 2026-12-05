<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Exporter\Engine\Pdf;

/**
 * Renders HTML and its assets into a PDF. An engine declares what it can do and how large a report
 * it accepts, so the exporter refuses an impossible combination instead of producing a broken page.
 */
interface PdfEngine
{
    public function id(): string;

    /**
     * Whether the renderer runs outside this process, which makes the PHP memory figure meaningless
     * for it.
     */
    public function isRemote(): bool;

    /**
     * The rows this engine accepts in one document, measured rather than guessed.
     */
    public function maxRows(): int;

    /**
     * @param array<string, string> $assets asset file name to the file that holds it
     */
    public function render(string $html, array $assets): string;
}
