<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Support;

use PHPUnit\Framework\Assert;
use RuntimeException;

/**
 * Reads a finished PDF with poppler, the way a reviewer would: what the document says, which fonts
 * it carries, which images are on which page, and how big its pages are. Nothing here renders; it
 * only inspects, so a test can state what a reader receives instead of what the code intended.
 */
final class Pdf
{
    private const TOOLS = ['pdfinfo', 'pdffonts', 'pdfimages', 'pdftotext', 'pdftoppm'];

    /**
     * Skips the calling test when the machine cannot inspect a PDF at all.
     */
    public static function requireTools(): void
    {
        foreach (self::TOOLS as $tool) {
            if (self::which($tool) === null) {
                Assert::markTestSkipped($tool . ' is not installed on this machine');
            }
        }
    }

    /**
     * @return array<string, string> the fields pdfinfo prints, keyed by their label
     */
    public static function info(string $path): array
    {
        $fields = [];

        foreach (self::run('pdfinfo', [$path]) as $line) {
            $parts = explode(':', $line, 2);

            if (count($parts) === 2) {
                $fields[$parts[0]] = trim($parts[1]);
            }
        }

        return $fields;
    }

    /**
     * @return list<array{name: string, type: string, emb: string}>
     */
    public static function fonts(string $path): array
    {
        $fonts = [];

        foreach (array_slice(self::run('pdffonts', [$path]), 2) as $line) {
            $columns = preg_split('/\s+/', trim($line)) ?: [];

            // The row ends with uni, object and id, so the embedded flag is the fifth column from
            // the right, whatever the font type printed between the name and the encoding.
            if (count($columns) >= 8) {
                $fonts[] = [
                    'name' => $columns[0],
                    'type' => implode(' ', array_slice($columns, 1, count($columns) - 7)),
                    'emb' => $columns[count($columns) - 5],
                ];
            }
        }

        return $fonts;
    }

    /**
     * @return list<array{page: int, type: string, width: int, height: int, 'x-ppi': int}>
     */
    public static function images(string $path): array
    {
        $images = [];

        foreach (array_slice(self::run('pdfimages', ['-list', $path]), 2) as $line) {
            $columns = preg_split('/\s+/', trim($line)) ?: [];

            if (count($columns) >= 15) {
                $images[] = [
                    'page' => (int) $columns[0],
                    'type' => $columns[2],
                    'width' => (int) $columns[3],
                    'height' => (int) $columns[4],
                    'x-ppi' => (int) $columns[12],
                ];
            }
        }

        return $images;
    }

    /**
     * The text of the whole document, or of one page when a page is named.
     */
    public static function text(string $path, ?int $page = null): string
    {
        $arguments = ['-enc', 'UTF-8'];

        if ($page !== null) {
            $arguments = [...$arguments, '-f', (string) $page, '-l', (string) $page];
        }

        return implode("\n", self::run('pdftotext', [...$arguments, $path, '-']));
    }

    /**
     * @param list<string> $arguments
     *
     * @return list<string>
     */
    private static function run(string $tool, array $arguments): array
    {
        $command = escapeshellcmd($tool) . ' ' . implode(' ', array_map('escapeshellarg', $arguments));
        $output = [];
        $status = 0;
        exec($command . ' 2>/dev/null', $output, $status);

        if ($status !== 0) {
            throw new RuntimeException($tool . ' failed with status ' . $status);
        }

        return $output;
    }

    private static function which(string $tool): ?string
    {
        $output = [];
        $status = 0;
        exec('command -v ' . escapeshellarg($tool), $output, $status);

        return $status === 0 && isset($output[0]) ? $output[0] : null;
    }
}
