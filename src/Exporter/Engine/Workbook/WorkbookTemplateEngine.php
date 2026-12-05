<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Exporter\Engine\Workbook;

/**
 * Fills a workbook a designer made: it keeps the styles, images and layout of the template and only
 * replaces the variables and the row area. A template engine loads the whole workbook, so it is
 * bounded by design and says how many rows it accepts.
 */
interface WorkbookTemplateEngine
{
    public function id(): string;

    /**
     * The rows this engine accepts in one filled workbook. A template path is not a stream.
     */
    public function maxRows(): int;

    /**
     * Loads the template and reports which variables it declares, so the exporter can refuse a
     * missing one before anything is written.
     *
     * @return list<string>
     */
    public function open(string $templatePath): array;

    /**
     * @param array<string, scalar|null> $variables
     */
    public function fillVariables(array $variables): void;

    /**
     * @param list<string|int|bool|null> $values
     */
    public function writeRow(array $values): void;

    public function save(string $path): void;

    public function discard(): void;
}
