<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Exporter\Engine\Spreadsheet;

/**
 * Writes a workbook row by row into a file. An engine is the only place a third-party spreadsheet
 * library is used, and it declares its own limits instead of the exporter guessing them.
 */
interface SpreadsheetEngine
{
    public function id(): string;

    /**
     * The format ids this engine can write, such as xlsx or ods.
     *
     * @return list<string>
     */
    public function formats(): array;

    /**
     * The rows one sheet of this format can hold before another sheet is needed.
     */
    public function maxRowsPerSheet(string $formatId): int;

    /**
     * The characters one cell of this format can hold.
     */
    public function maxCellLength(): int;

    public function open(string $path, string $formatId, string $sheetName): void;

    /**
     * Starts a new sheet in the same workbook, for a report that outgrew one sheet.
     */
    public function startSheet(string $sheetName): void;

    /**
     * @param list<string|int|bool|null> $values
     */
    public function writeRow(array $values): void;

    public function close(): void;

    /**
     * Releases everything without claiming the workbook is complete.
     */
    public function discard(): void;
}
