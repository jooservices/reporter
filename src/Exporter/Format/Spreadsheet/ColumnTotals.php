<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Exporter\Format\Spreadsheet;

use JOOservices\Reporter\Report\Column;
use JOOservices\Reporter\Report\ColumnType;

/**
 * Adds up the numeric columns of a report while the rows stream past, so a workbook can end with the
 * total a reader would otherwise compute by hand.
 *
 * Every sum is kept as a whole number of the smallest unit seen in that column, and rendered back
 * with that many decimal places. A decimal never passes through a float here: 0.1 + 0.2 is 0.3, and
 * a column of money adds up to the amount the database holds.
 */
final class ColumnTotals
{
    /** @var array<int, int> the running sum of each numeric column, in units of 10^-scale */
    private array $sums = [];

    /** @var array<int, int> how many decimal places each column has needed so far */
    private array $scales = [];

    /**
     * @param list<Column> $columns
     */
    public function __construct(private readonly array $columns)
    {
        foreach ($columns as $index => $column) {
            if ($column->type === ColumnType::Integer || $column->type === ColumnType::Decimal) {
                $this->sums[$index] = 0;
                $this->scales[$index] = 0;
            }
        }
    }

    public function wanted(): bool
    {
        return $this->sums !== [];
    }

    /**
     * @param list<string|int|bool|null> $values one presented row, in column order
     */
    public function add(array $values): void
    {
        foreach (array_keys($this->sums) as $index) {
            $value = $values[$index] ?? null;

            if (!is_int($value) && !is_string($value)) {
                continue;
            }

            $this->accumulate($index, (string) $value);
        }
    }

    /**
     * The totals row: the label in the first column, each numeric column's sum under itself, and
     * nothing anywhere else.
     *
     * @return list<string|int|bool|null>
     */
    public function row(string $label): array
    {
        $row = [];

        foreach (array_keys($this->columns) as $index) {
            $row[] = match (true) {
                $index === 0 => $label,
                isset($this->sums[$index]) => $this->render($index),
                default => null,
            };
        }

        return $row;
    }

    private function accumulate(int $index, string $value): void
    {
        if (preg_match('/^-?\d+(\.\d+)?$/', $value) !== 1) {
            return;
        }

        $digits = ltrim($value, '-');
        $point = strpos($digits, '.');
        $whole = $point === false ? $digits : substr($digits, 0, $point);
        $fraction = $point === false ? '' : substr($digits, $point + 1);
        $scale = max($this->scales[$index], strlen($fraction));
        $sign = str_starts_with($value, '-') ? -1 : 1;

        // Both the running sum and the new value are lifted to the finest scale either has needed,
        // so nothing is rounded away when a column mixes 10 and 10.25. The digits are read in base
        // ten explicitly, because a padded fraction such as "005" is decimal and not octal.
        $this->sums[$index] *= 10 ** ($scale - $this->scales[$index]);
        $this->sums[$index] += $sign * intval($whole . str_pad($fraction, $scale, '0'), 10);
        $this->scales[$index] = $scale;
    }

    private function render(int $index): string
    {
        $scale = $this->scales[$index];
        $sum = $this->sums[$index];

        if ($scale === 0) {
            return (string) $sum;
        }

        $digits = str_pad((string) abs($sum), $scale + 1, '0', STR_PAD_LEFT);
        $sign = $sum < 0 ? '-' : '';

        return $sign . substr($digits, 0, -$scale) . '.' . substr($digits, -$scale);
    }
}
