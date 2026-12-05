<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Exporter\Engine\Workbook;

use PhpOffice\PhpSpreadsheet\Spreadsheet;

/**
 * Loads a template workbook. It exists so the engine can be given a workbook in a test and the
 * release of a loaded workbook can be observed.
 */
interface WorkbookLoader
{
    public function load(string $path): Spreadsheet;
}
