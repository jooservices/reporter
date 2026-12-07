<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Exporter\Format\Spreadsheet;

/**
 * How a workbook is written: the name of the first sheet, what happens when a report outgrows one
 * sheet, whether untrusted values are kept from becoming formulas, how the sheet is presented to a
 * reader, and whether it ends with a totals row.
 */
final readonly class SpreadsheetOptions
{
    public const ON_OVERFLOW_SPLIT = 'split';

    public const ON_OVERFLOW_REJECT = 'reject';

    public function __construct(
        public string $sheetName = 'Report',
        public string $onOverflow = self::ON_OVERFLOW_SPLIT,
        public bool $sanitizeFormulas = true,
        public SheetPresentation $presentation = new SheetPresentation(),
        public ?string $totalsLabel = null,
    ) {
    }

    /**
     * A workbook ends with a totals row only when the caller asked for one by naming its label; a
     * total nobody asked for is a row a reader has to recognise and skip.
     */
    public function hasTotals(): bool
    {
        return $this->totalsLabel !== null;
    }

    public function splitsOnOverflow(): bool
    {
        return $this->onOverflow === self::ON_OVERFLOW_SPLIT;
    }
}
