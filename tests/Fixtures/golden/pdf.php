<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Fixtures\Golden;

use RuntimeException;

/**
 * @phpstan-type GoldenPdfFont array{name: string, type: string, embedded: string}
 * @phpstan-type GoldenPdfImage array{page: int, type: string, width: int, height: int, colour: string, ppi: int}
 * @phpstan-type GoldenPdfRecord array{pages: int, pageSize: string, fonts: list<GoldenPdfFont>,
 *     images: list<GoldenPdfImage>, text: array<string, string>}
 *
 * Records what a reader sees in the two finished PDF reports: how many pages, how big they are,
 * which fonts are embedded, which images are placed where, and the text of every page.
 *
 * A PDF cannot be compared byte for byte, because it carries a creation date and object ids that
 * change on every render. This record is what can be compared: everything a reader perceives. The
 * recorded file is the approval; a change in it is a change in the report and must be reviewed.
 */
final class GoldenPdf
{
    /** The reports the example writes, and the file each lands in. */
    public const REPORTS = ['clinic-outpatient', 'school-term'];

    /** A fixed report date, so the same data always produces the same document. */
    public const PREPARED_AT = '2026-12-06T09:00:00+07:00';

    /**
     * Builds both reports with the published example and records them.
     *
     * @return array<string, GoldenPdfRecord>
     */
    public static function record(): array
    {
        $directory = sys_get_temp_dir() . '/jrpt-golden-pdf-' . bin2hex(random_bytes(6));

        if (!mkdir($directory) && !is_dir($directory)) {
            throw new RuntimeException('Could not create ' . $directory);
        }

        try {
            self::build($directory);
            $recorded = [];

            foreach (self::REPORTS as $report) {
                $recorded[$report] = self::describe($directory . '/' . $report . '.pdf');
            }

            return $recorded;
        } finally {
            foreach (glob($directory . '/*') ?: [] as $leftover) {
                unlink($leftover);
            }

            rmdir($directory);
        }
    }

    /**
     * Everything about one document that a reader can perceive.
     *
     * @return GoldenPdfRecord
     */
    public static function describe(string $path): array
    {
        $info = self::info($path);
        $pages = (int) ($info['Pages'] ?? 0);
        $text = [];

        for ($page = 1; $page <= $pages; ++$page) {
            $text['page-' . $page] = self::normalize(self::text($path, $page));
        }

        return [
            'pages' => $pages,
            'pageSize' => $info['Page size'] ?? 'unknown',
            'fonts' => self::fonts($path),
            'images' => self::images($path),
            'text' => $text,
        ];
    }

    /**
     * Writes both reports into a directory with the published example, at the fixed report date.
     */
    public static function build(string $directory): void
    {
        $command = sprintf(
            'cd %s && REPORTER_PREPARED_AT=%s php examples/pdf/export.php %s 2>&1',
            escapeshellarg(dirname(__DIR__, 3)),
            escapeshellarg(self::PREPARED_AT),
            escapeshellarg($directory),
        );
        $output = [];
        $status = 0;
        exec($command, $output, $status);

        if ($status !== 0) {
            throw new RuntimeException("The PDF example failed:\n" . implode("\n", $output));
        }
    }

    /**
     * @return array<string, string>
     */
    private static function info(string $path): array
    {
        $fields = [];

        foreach (self::run('pdfinfo ' . escapeshellarg($path)) as $line) {
            $parts = explode(':', $line, 2);

            if (count($parts) === 2) {
                $fields[$parts[0]] = trim($parts[1]);
            }
        }

        return $fields;
    }

    /**
     * The fonts without their subset prefix, which the renderer assigns per run.
     *
     * @return list<GoldenPdfFont>
     */
    private static function fonts(string $path): array
    {
        $fonts = [];

        foreach (array_slice(self::run('pdffonts ' . escapeshellarg($path)), 2) as $line) {
            $columns = preg_split('/\s+/', trim($line)) ?: [];

            if (count($columns) >= 8) {
                $fonts[] = [
                    'name' => (string) preg_replace('/^[A-Z]{6}\+/', '', $columns[0]),
                    'type' => implode(' ', array_slice($columns, 1, count($columns) - 7)),
                    'embedded' => $columns[count($columns) - 5],
                ];
            }
        }

        return $fonts;
    }

    /**
     * @return list<GoldenPdfImage>
     */
    private static function images(string $path): array
    {
        $images = [];

        foreach (array_slice(self::run('pdfimages -list ' . escapeshellarg($path)), 2) as $line) {
            $columns = preg_split('/\s+/', trim($line)) ?: [];

            if (count($columns) >= 15) {
                $images[] = [
                    'page' => (int) $columns[0],
                    'type' => $columns[2],
                    'width' => (int) $columns[3],
                    'height' => (int) $columns[4],
                    'colour' => $columns[5],
                    'ppi' => (int) $columns[12],
                ];
            }
        }

        return $images;
    }

    private static function text(string $path, int $page): string
    {
        $command = sprintf(
            'pdftotext -enc UTF-8 -f %d -l %d %s -',
            $page,
            $page,
            escapeshellarg($path),
        );

        return implode("\n", self::run($command));
    }

    /**
     * The page text as a reader reads it: the layout's line breaks inside a sentence or a cell carry
     * no meaning, so every run of whitespace becomes one space.
     */
    private static function normalize(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    /**
     * @return list<string>
     */
    private static function run(string $command): array
    {
        $output = [];
        $status = 0;
        exec($command . ' 2>/dev/null', $output, $status);

        if ($status !== 0) {
            throw new RuntimeException($command . ' failed with status ' . $status);
        }

        return $output;
    }
}
