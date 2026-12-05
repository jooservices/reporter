<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Exporter\Engine\Workbook;

use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

/**
 * Reads a template workbook from disk with PhpSpreadsheet.
 */
final class PhpSpreadsheetLoader implements WorkbookLoader
{
    public function load(string $path): Spreadsheet
    {
        return IOFactory::load($path);
    }
}
