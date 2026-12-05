<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Unit\Exporter\Workbook;

use JOOservices\Reporter\Exception\CapabilityException;
use JOOservices\Reporter\Exception\MappingException;
use JOOservices\Reporter\Exporter\Engine\Workbook\PhpSpreadsheetTemplateEngine;
use PHPUnit\Framework\TestCase;

final class PhpSpreadsheetTemplateEngineTest extends TestCase
{
    public function testNamesItselfAndItsBoundedRowLimit(): void
    {
        $engine = new PhpSpreadsheetTemplateEngine();

        self::assertSame('phpspreadsheet', $engine->id());
        self::assertSame(50_000, $engine->maxRows(), 'a template path loads the whole workbook');
    }

    public function testReportsTheVariablesTheTemplateDeclares(): void
    {
        $declared = (new PhpSpreadsheetTemplateEngine())->open($this->template('outpatient.xlsx'));

        sort($declared);

        self::assertSame(['period', 'timezone'], $declared);
    }

    public function testRefusesATemplateThatDeclaresNoRowArea(): void
    {
        try {
            (new PhpSpreadsheetTemplateEngine())->open($this->template('no-row-area.xlsx'));
            self::fail('a template with nowhere to put the rows cannot be filled');
        } catch (CapabilityException $failure) {
            self::assertSame('The template declares no row area.', $failure->getMessage());
            self::assertSame(
                [
                    'engine' => 'phpspreadsheet',
                    'template' => $this->template('no-row-area.xlsx'),
                    'marker' => '{{rows}}',
                ],
                $failure->context(),
            );
        }
    }

    public function testRefusesATemplateThatIsNotThere(): void
    {
        try {
            (new PhpSpreadsheetTemplateEngine())->open('/nonexistent/template.xlsx');
            self::fail('a template that does not exist cannot be opened');
        } catch (CapabilityException $failure) {
            self::assertSame('The template workbook does not exist.', $failure->getMessage());
            self::assertSame(
                ['engine' => 'phpspreadsheet', 'template' => '/nonexistent/template.xlsx'],
                $failure->context(),
            );
        }
    }

    public function testRefusesToFillAVariableTheReportLeftOut(): void
    {
        $engine = new PhpSpreadsheetTemplateEngine();
        $engine->open($this->template('outpatient.xlsx'));

        try {
            $engine->fillVariables(['period' => '2026-11']);
            self::fail('a declared variable that was not filled must be reported');
        } catch (MappingException $failure) {
            self::assertSame(
                ['engine' => 'phpspreadsheet', 'variable' => 'timezone'],
                $failure->context(),
            );
        } finally {
            $engine->discard();
        }
    }

    public function testReadsAVariableWhateverCaseTheDesignerUsedAndIgnoresNumericCells(): void
    {
        $engine = new PhpSpreadsheetTemplateEngine();

        self::assertSame(['period'], $engine->open($this->template('mixed-case.xlsx')));

        $engine->discard();
    }

    public function testWritesANonStringVariableAsText(): void
    {
        $path = sys_get_temp_dir() . '/jrpt-vars-' . bin2hex(random_bytes(6)) . '.xlsx';
        $engine = new PhpSpreadsheetTemplateEngine();
        $engine->open($this->template('mixed-case.xlsx'));
        $engine->fillVariables(['period' => 202611]);
        $engine->writeRow(['first row']);
        $engine->save($path);

        $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($path)->getActiveSheet();

        self::assertSame('202611', $sheet->getCell('A1')->getFormattedValue());
        self::assertSame('first row', $sheet->getCell('A3')->getFormattedValue(), 'rows land at the marker');

        unlink($path);
    }

    public function testSaveLeavesTheEngineClosedSoItCannotBeReusedByAccident(): void
    {
        $path = sys_get_temp_dir() . '/jrpt-saved-' . bin2hex(random_bytes(6)) . '.xlsx';
        $engine = new PhpSpreadsheetTemplateEngine();
        $engine->open($this->template('mixed-case.xlsx'));
        $engine->fillVariables(['period' => '2026-11']);
        $engine->save($path);

        self::assertFileExists($path);

        try {
            $engine->writeRow(['after save']);
            self::fail('a saved workbook is closed');
        } catch (CapabilityException $failure) {
            self::assertSame('This engine was not opened.', $failure->getMessage());
        } finally {
            unlink($path);
        }
    }

    public function testASecondOpenStartsItsRowsAtTheMarkerAgain(): void
    {
        $first = sys_get_temp_dir() . '/jrpt-first-' . bin2hex(random_bytes(6)) . '.xlsx';
        $second = sys_get_temp_dir() . '/jrpt-second-' . bin2hex(random_bytes(6)) . '.xlsx';
        $engine = new PhpSpreadsheetTemplateEngine();

        $engine->open($this->template('mixed-case.xlsx'));
        $engine->fillVariables(['period' => '2026-11']);
        $engine->writeRow(['one']);
        $engine->writeRow(['two']);
        $engine->save($first);

        $engine->open($this->template('mixed-case.xlsx'));
        $engine->fillVariables(['period' => '2026-12']);
        $engine->writeRow(['again']);
        $engine->save($second);

        $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($second)->getActiveSheet();

        self::assertSame('again', $sheet->getCell('A3')->getFormattedValue(), 'the cursor was reset');
        self::assertSame('', $sheet->getCell('A4')->getFormattedValue(), 'nothing of the first run remains');

        unlink($first);
        unlink($second);
    }

    public function testRefusesToWriteOrFillBeforeItWasOpened(): void
    {
        $engine = new PhpSpreadsheetTemplateEngine();

        try {
            $engine->writeRow(['a']);
            self::fail('an engine that was never opened cannot write');
        } catch (CapabilityException $failure) {
            self::assertSame('This engine was not opened.', $failure->getMessage());
        }

        try {
            $engine->fillVariables([]);
            self::fail('an engine that was never opened cannot fill');
        } catch (CapabilityException $failure) {
            self::assertSame(['engine' => 'phpspreadsheet'], $failure->context());
        }
    }

    public function testDiscardReleasesTheLoadedWorkbook(): void
    {
        $loader = new class implements \JOOservices\Reporter\Exporter\Engine\Workbook\WorkbookLoader {
            public ?\PhpOffice\PhpSpreadsheet\Spreadsheet $loaded = null;

            public function load(string $path): \PhpOffice\PhpSpreadsheet\Spreadsheet
            {
                $this->loaded = (new \JOOservices\Reporter\Exporter\Engine\Workbook\PhpSpreadsheetLoader())
                    ->load($path);

                return $this->loaded;
            }
        };

        $engine = new PhpSpreadsheetTemplateEngine($loader);
        $engine->open($this->template('mixed-case.xlsx'));

        self::assertNotNull($loader->loaded);
        self::assertSame(1, $loader->loaded->getSheetCount());

        $engine->discard();

        self::assertSame(0, $loader->loaded->getSheetCount(), 'the workbook was released, not just forgotten');

        $engine->discard();

        self::assertSame(0, $loader->loaded->getSheetCount(), 'discarding again is safe when nothing is loaded');
    }

    public function testWritesANonStringVariableOfEveryKindAsText(): void
    {
        $path = sys_get_temp_dir() . '/jrpt-bool-' . bin2hex(random_bytes(6)) . '.xlsx';
        $engine = new PhpSpreadsheetTemplateEngine();
        $engine->open($this->template('mixed-case.xlsx'));
        $engine->fillVariables(['period' => true]);
        $engine->save($path);

        $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($path)->getActiveSheet();

        self::assertSame('1', $sheet->getCell('A1')->getFormattedValue(), 'a boolean becomes its text');
        self::assertSame(
            \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING,
            $sheet->getCell('A1')->getDataType(),
            'and it is stored as text, never as a value a spreadsheet would reinterpret',
        );

        unlink($path);
    }

    public function testDiscardLeavesTheEngineClosed(): void
    {
        $engine = new PhpSpreadsheetTemplateEngine();
        $engine->open($this->template('outpatient.xlsx'));
        $engine->discard();

        $this->expectException(CapabilityException::class);
        $this->expectExceptionMessage('This engine was not opened.');

        $engine->writeRow(['a']);
    }

    private function template(string $name): string
    {
        return dirname(__DIR__, 3) . '/Fixtures/templates/' . $name;
    }
}
