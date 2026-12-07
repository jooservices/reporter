<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Exporter\Format\Spreadsheet;

use JOOservices\Reporter\Exception\ConfigurationException;

/**
 * How a sheet should look when a reader opens it: how wide its columns are, and whether the header
 * row stays in view while they scroll. It carries no values and no formatting rules - only what a
 * reader needs in order to read the sheet at all.
 */
final readonly class SheetPresentation
{
    /** @var array<positive-int, float> */
    public array $columnWidths;

    /**
     * @param array<int, float> $columnWidths one-based column number to width, in character units
     */
    public function __construct(
        array $columnWidths = [],
        public ?float $defaultColumnWidth = null,
        public bool $freezeHeader = false,
    ) {
        $widths = [];

        foreach ($columnWidths as $column => $width) {
            $this->refuseUnusable($column, $width);
            $widths[$column] = $width;
        }

        /** @var array<positive-int, float> $widths */
        $this->columnWidths = $widths;

        if ($defaultColumnWidth !== null && $defaultColumnWidth <= 0.0) {
            throw new ConfigurationException('A column width must be positive.', [
                'defaultColumnWidth' => $defaultColumnWidth,
            ]);
        }
    }

    public function isEmpty(): bool
    {
        return $this->columnWidths === [] && $this->defaultColumnWidth === null && !$this->freezeHeader;
    }

    private function refuseUnusable(int $column, float $width): void
    {
        if ($column < 1) {
            throw new ConfigurationException('A column is numbered from one.', ['column' => $column]);
        }

        if ($width <= 0.0) {
            throw new ConfigurationException('A column width must be positive.', [
                'column' => $column,
                'width' => $width,
            ]);
        }
    }
}
