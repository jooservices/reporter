<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Exporter\Engine\Spreadsheet;

use JOOservices\Reporter\Exception\CapabilityException;
use JOOservices\Reporter\Exporter\Format\Spreadsheet\SheetPresentation;
use JOOservices\Reporter\Format;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\AbstractWriterMultiSheets;
use OpenSpout\Writer\ODS\Options as OdsOptions;
use OpenSpout\Writer\ODS\Writer as OdsWriter;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Options as XlsxOptions;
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

    private SheetPresentation $presentation;

    public function __construct()
    {
        $this->presentation = new SheetPresentation();
    }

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

    /**
     * Only the XLSX writer carries a sheet view, so only XLSX can keep its header in place. ODS is
     * told so rather than given a sheet that quietly scrolls away.
     */
    public function supportsFrozenHeader(string $formatId): bool
    {
        return $formatId === Format::XLSX;
    }

    public function present(SheetPresentation $presentation): void
    {
        $this->presentation = $presentation;
    }

    public function open(string $path, string $formatId, string $sheetName): void
    {
        $writer = match ($formatId) {
            Format::XLSX => new XlsxWriter($this->widths(
                new XlsxOptions(DEFAULT_COLUMN_WIDTH: $this->presentation->defaultColumnWidth),
            )),
            Format::ODS => new OdsWriter($this->widths(
                new OdsOptions(DEFAULT_COLUMN_WIDTH: $this->presentation->defaultColumnWidth),
            )),
            default => throw new CapabilityException('This engine does not write that format.', [
                'engine' => $this->id(),
                'format' => $formatId,
            ]),
        };

        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName($sheetName);
        $this->freeze($writer);

        $this->writer = $writer;
        $this->path = $path;
    }

    public function startSheet(string $sheetName): void
    {
        $writer = $this->opened();
        $writer->addNewSheetAndMakeItCurrent()->setName($sheetName);
        $this->freeze($writer);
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

    /**
     * @template T of OdsOptions|XlsxOptions
     *
     * @param T $options
     *
     * @return T
     */
    private function widths(OdsOptions|XlsxOptions $options): OdsOptions|XlsxOptions
    {
        foreach ($this->presentation->columnWidths as $column => $width) {
            $options->setColumnWidth($width, $column);
        }

        return $options;
    }

    /**
     * Keeps the header row of the current sheet in view. Every sheet gets it, including the ones a
     * long report continues on, because a reader scrolling the second sheet needs it just as much.
     */
    private function freeze(AbstractWriterMultiSheets $writer): void
    {
        if (!$this->presentation->freezeHeader || !$writer instanceof XlsxWriter) {
            return;
        }

        $writer->getCurrentSheet()->setSheetView(new SheetView(freezeRow: 2));
    }

    private function opened(): AbstractWriterMultiSheets
    {
        if (!$this->writer instanceof AbstractWriterMultiSheets) {
            throw new CapabilityException('This engine was not opened.', ['engine' => $this->id()]);
        }

        return $this->writer;
    }
}
