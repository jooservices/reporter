<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Exporter\Engine\Spreadsheet;

use JOOservices\Reporter\Exception\CapabilityException;
use JOOservices\Reporter\Format;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\AbstractWriterMultiSheets;
use OpenSpout\Writer\ODS\Writer as OdsWriter;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;

/**
 * The streaming spreadsheet engine: OpenSpout writes XLSX and ODS row by row, so a workbook does not
 * have to fit in memory. Values keep the type their column declared, so a spreadsheet shows a number
 * as a number and a decimal keeps every digit it was given.
 */
final class OpenSpoutEngine implements SpreadsheetEngine
{
    /**
     * Both formats this engine writes hold the same number of rows in one sheet.
     */
    private const MAX_ROWS_PER_SHEET = 1_048_576;

    private const MAX_CELL_LENGTH = 32_767;

    private ?AbstractWriterMultiSheets $writer = null;

    private ?string $path = null;

    public function id(): string
    {
        return 'openspout';
    }

    /**
     * @return list<string>
     */
    public function formats(): array
    {
        return [Format::XLSX, Format::ODS];
    }

    public function maxRowsPerSheet(string $formatId): int
    {
        return self::MAX_ROWS_PER_SHEET;
    }

    public function maxCellLength(): int
    {
        return self::MAX_CELL_LENGTH;
    }

    public function open(string $path, string $formatId, string $sheetName): void
    {
        $writer = match ($formatId) {
            Format::XLSX => new XlsxWriter(),
            Format::ODS => new OdsWriter(),
            default => throw new CapabilityException('This engine does not write that format.', [
                'engine' => $this->id(),
                'format' => $formatId,
            ]),
        };

        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName($sheetName);

        $this->writer = $writer;
        $this->path = $path;
    }

    public function startSheet(string $sheetName): void
    {
        $this->opened()->addNewSheetAndMakeItCurrent()->setName($sheetName);
    }

    /**
     * @param list<string|int|bool|null> $values
     */
    public function writeRow(array $values): void
    {
        $cells = [];

        foreach ($values as $value) {
            $cells[] = Cell::fromValue($value);
        }

        $this->opened()->addRow(new Row($cells));
    }

    public function close(): void
    {
        $this->opened()->close();
        $this->writer = null;
        $this->path = null;
    }

    public function discard(): void
    {
        $writer = $this->writer;
        $path = $this->path;
        $this->writer = null;
        $this->path = null;

        $writer?->close();

        if ($path !== null && is_file($path)) {
            unlink($path);
        }
    }

    private function opened(): AbstractWriterMultiSheets
    {
        if (!$this->writer instanceof AbstractWriterMultiSheets) {
            throw new CapabilityException('This engine was not opened.', ['engine' => $this->id()]);
        }

        return $this->writer;
    }
}
