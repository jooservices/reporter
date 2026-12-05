<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Exporter\Format\Spreadsheet;

/**
 * How a workbook is written: the name of the first sheet, what happens when a report outgrows one
 * sheet, and whether untrusted values are kept from becoming formulas.
 */
final readonly class SpreadsheetOptions
{
    public const ON_OVERFLOW_SPLIT = 'split';

    public const ON_OVERFLOW_REJECT = 'reject';

    public function __construct(
        public string $sheetName = 'Report',
        public string $onOverflow = self::ON_OVERFLOW_SPLIT,
        public bool $sanitizeFormulas = true,
    ) {
    }

    public function splitsOnOverflow(): bool
    {
        return $this->onOverflow === self::ON_OVERFLOW_SPLIT;
    }
}
