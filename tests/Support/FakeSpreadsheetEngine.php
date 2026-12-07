<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Support;

use JOOservices\Reporter\Exporter\Engine\Spreadsheet\SpreadsheetEngine;
use JOOservices\Reporter\Exporter\Format\Spreadsheet\SheetPresentation;
use RuntimeException;
use Throwable;

/**
 * A spreadsheet engine that records what it was asked to write instead of producing a workbook, so
 * the exporter's own rules - sheet overflow, cell length, cleanup - can be asserted without a
 * third-party library and without a file.
 */
final class FakeSpreadsheetEngine implements SpreadsheetEngine
{
    /** @var list<string> */
    public array $sheets = [];

    /** @var list<list<string|int|bool|null>> */
    public array $rows = [];

    public bool $closed = false;

    public bool $discarded = false;

    public ?string $path = null;

    /**
     * @param list<string> $formats
     */
    public function __construct(
        private readonly int $maxRowsPerSheet = 3,
        private readonly int $maxCellLength = 10,
        private readonly array $formats = ['xlsx', 'ods'],
        private readonly ?Throwable $failAfter = null,
        private readonly int $failAfterRows = 0,
        private readonly bool $failOnDiscard = false,
    ) {
    }

    public function id(): string
    {
        return 'fake';
    }

    /**
     * @return list<string>
     */
    public function formats(): array
    {
        return $this->formats;
    }

    public function maxRowsPerSheet(string $formatId): int
    {
        return $this->maxRowsPerSheet;
    }

    public ?SheetPresentation $presentation = null;

    /** Which format this engine claims it can freeze a header for; null means every one. */
    public ?string $freezesHeaderFor = null;

    public function supportsFrozenHeader(string $formatId): bool
    {
        return $this->freezesHeaderFor === null || $formatId === $this->freezesHeaderFor;
    }

    public function present(SheetPresentation $presentation): void
    {
        $this->presentation = $presentation;
    }

    public function maxCellLength(): int
    {
        return $this->maxCellLength;
    }

    public function open(string $path, string $formatId, string $sheetName): void
    {
        $this->path = $path;
        $this->sheets[] = $sheetName;
        file_put_contents($path, 'staged workbook');
    }

    public function startSheet(string $sheetName): void
    {
        $this->sheets[] = $sheetName;
    }

    /**
     * @param list<string|int|bool|null> $values
     */
    public function writeRow(array $values): void
    {
        if ($this->failAfter !== null && count($this->rows) === $this->failAfterRows) {
            throw $this->failAfter;
        }

        $this->rows[] = $values;
    }

    public function close(): void
    {
        if ($this->path === null) {
            throw new RuntimeException('closed without being opened');
        }

        $this->closed = true;
    }

    public function discard(): void
    {
        $this->discarded = true;

        if ($this->failOnDiscard) {
            throw new RuntimeException('this engine cannot even throw its workbook away');
        }

        if ($this->path !== null && is_file($this->path)) {
            unlink($this->path);
        }
    }
}
