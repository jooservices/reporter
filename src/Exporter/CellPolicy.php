<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Exporter;

/**
 * How untrusted values are written into a cell of a spreadsheet-like format. A value a spreadsheet
 * would evaluate as a formula is prefixed so it is read as text; the number of values changed is
 * reported, because the policy alters what the reader sees.
 *
 * CSV and the spreadsheet exporters share this one policy so the same report is identical in both.
 */
final class CellPolicy
{
    private const FORMULA_STARTS = ['=', '+', '-', '@', "\t", "\r"];

    private int $sanitized = 0;

    public function __construct(private readonly bool $sanitizeFormulas = true)
    {
    }

    public function apply(string|int|bool|null $value): string
    {
        $text = $this->asText($value);

        if (!$this->sanitizeFormulas) {
            return $text;
        }

        if ($text === '') {
            return $text;
        }

        if (!in_array($text[0], self::FORMULA_STARTS, true)) {
            return $text;
        }

        ++$this->sanitized;

        return "'" . $text;
    }

    public function sanitizedCells(): int
    {
        return $this->sanitized;
    }

    private function asText(string|int|bool|null $value): string
    {
        if ($value === null) {
            return '';
        }

        if ($value === true) {
            return 'true';
        }

        if ($value === false) {
            return 'false';
        }

        return (string) $value;
    }
}
