<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Exporter\Engine\Workbook;

use JOOservices\Reporter\Exception\CapabilityException;
use JOOservices\Reporter\Exception\MappingException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx as XlsxWriter;

/**
 * Fills a designed XLSX workbook through PhpSpreadsheet. A variable is written as `{{name}}` in a
 * cell of the template and the row area starts at the cell holding `{{rows}}`; everything else the
 * designer made - styles, column widths, images, headers and footers - is left exactly as it is.
 */
final class PhpSpreadsheetTemplateEngine implements WorkbookTemplateEngine
{
    private const ROW_MARKER = '{{rows}}';

    private const VARIABLE_PATTERN = '/\{\{([a-z0-9_]+)\}\}/i';

    private const MAX_ROWS = 50_000;

    private ?Spreadsheet $workbook = null;

    private bool $rowArea = false;

    /** @var array<string, array{sheet: int, cell: string}> */
    private array $variables = [];

    private int $rowSheetIndex = 0;

    private int $rowColumnIndex = 1;

    private int $rowCursor = 1;

    public function __construct(private readonly WorkbookLoader $loader = new PhpSpreadsheetLoader())
    {
    }

    public function id(): string
    {
        return 'phpspreadsheet';
    }

    public function maxRows(): int
    {
        return self::MAX_ROWS;
    }

    /**
     * @return list<string>
     */
    public function open(string $templatePath): array
    {
        if (!is_file($templatePath)) {
            throw new CapabilityException('The template workbook does not exist.', [
                'engine' => $this->id(),
                'template' => $templatePath,
            ]);
        }

        $workbook = $this->loader->load($templatePath);
        $this->workbook = $workbook;
        $this->variables = [];
        $this->rowArea = false;

        foreach ($workbook->getAllSheets() as $index => $sheet) {
            $this->scan($sheet, $index);
        }

        if (!$this->rowArea) {
            throw new CapabilityException('The template declares no row area.', [
                'engine' => $this->id(),
                'template' => $templatePath,
                'marker' => self::ROW_MARKER,
            ]);
        }

        return array_keys($this->variables);
    }

    /**
     * @param array<string, scalar|null> $variables
     */
    public function fillVariables(array $variables): void
    {
        $workbook = $this->opened();

        foreach ($this->variables as $name => $location) {
            if (!array_key_exists($name, $variables)) {
                throw new MappingException('The template declares a variable the report did not fill.', [
                    'engine' => $this->id(),
                    'variable' => $name,
                ]);
            }

            $sheet = $workbook->getSheet($location['sheet']);
            $value = $variables[$name];
            $sheet->getCell($location['cell'])->setValueExplicit(
                $value === null ? '' : strval($value),
                DataType::TYPE_STRING,
            );
        }
    }

    /**
     * @param list<string|int|bool|null> $values
     */
    public function writeRow(array $values): void
    {
        $sheet = $this->opened()->getSheet($this->rowSheetIndex);
        $column = $this->rowColumnIndex;

        foreach ($values as $value) {
            $cell = $sheet->getCell(Coordinate::stringFromColumnIndex($column) . $this->rowCursor);

            if (is_string($value)) {
                $cell->setValueExplicit($value, DataType::TYPE_STRING);
            } else {
                $cell->setValue($value);
            }

            ++$column;
        }

        ++$this->rowCursor;
    }

    public function save(string $path): void
    {
        (new XlsxWriter($this->opened()))->save($path);
        $this->discard();
    }

    public function discard(): void
    {
        $workbook = $this->workbook;
        $this->workbook = null;
        $this->variables = [];

        // Releasing the worksheets is what frees a loaded workbook; open() resets everything else.
        $workbook?->disconnectWorksheets();
    }

    private function scan(Worksheet $sheet, int $index): void
    {
        foreach ($sheet->getRowIterator() as $row) {
            foreach ($row->getCellIterator() as $cell) {
                $value = $cell->getValue();

                if (is_string($value)) {
                    if ($value === self::ROW_MARKER) {
                        $this->rowArea = true;
                        $this->rowSheetIndex = $index;
                        $this->rowColumnIndex = Coordinate::columnIndexFromString($cell->getColumn());
                        $this->rowCursor = $row->getRowIndex();
                        $cell->setValue(null);
                    } elseif (preg_match(self::VARIABLE_PATTERN, $value, $matches) === 1) {
                        // A template may spell a variable in any case; the report fills it by its
                        // lower-case name.
                        $this->variables[strtolower($matches[1])] = [
                            'sheet' => $index,
                            'cell' => $cell->getCoordinate(),
                        ];
                    }
                }
            }
        }
    }

    private function opened(): Spreadsheet
    {
        if (!$this->workbook instanceof Spreadsheet) {
            throw new CapabilityException('This engine was not opened.', ['engine' => $this->id()]);
        }

        return $this->workbook;
    }
}
