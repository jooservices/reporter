# BR to acceptance to test

Every business requirement Phase 1 covers maps to the tests that prove it. `tools/check-traceability`
fails when a test named here no longer exists, so the map cannot rot while the suite changes.

| BR | What it requires | Proving tests |
|---|---|---|
| BR-01 | A Composer package under `JOOservices\Reporter\` works as an ordinary PHP service | `Tests\Integration\CleanConsumerTest::testNoFrameworkClassIsLoadedByTheCoreService`, `Tests\Smoke\ExampleConsumersTest::testThePlainConsumerLoadsNoFrameworkClass`, `Tests\Smoke\ExampleConsumersTest::testBothConsumersPublishTheSameArtifact` |
| BR-02 | Independent report types share one pipeline | `Tests\Integration\CleanConsumerTest::testTwoIndependentReportsShareOneServiceWithoutEditingIt`, `Tests\Unit\Report\ReportRegistryTest::testResolvesEveryRegisteredReportById` |
| BR-03 | Input accepts arrays and DTOs, and mapping failures are explicit | `Tests\Unit\Report\ReportInputTest::testCarriesRowsAndParameters`, `Tests\Unit\Report\ReportInputTest::testCarriesAnObject`, `Tests\Unit\Report\ReportInputTest::testAskingForRowsOnAnObjectInputIsAMappingFailure`, `Tests\Unit\Report\ReportInputTest::testAskingForAnObjectOnRowsInputIsAMappingFailure`, `Tests\Unit\Report\ReportPlanTest::testAMissingColumnInARowIsAMappingFailure` |
| BR-05 | CSV has a documented output contract and a verified artifact | `Tests\Unit\Exporter\Csv\CsvExporterTest::testEnclosesOnlyWhatRfc4180Requires`, `Tests\Unit\Exporter\Csv\CsvExporterTest::testWritesHeadersOnlyForAnEmptyReport`, `Tests\Integration\CsvArtifactTest::testAnExportedCsvIsRecoveredByAnIndependentReader` |
| BR-10 | Results are written locally or to a developer-provided store, and a failed export publishes nothing | `Tests\Unit\Files\LocalFileStoreTest::testPublishesOnlyWhenTheWriteIsComplete`, `Tests\Unit\Files\LocalFileStoreTest::testDiscardRemovesTheStagedFileAndPublishesNothing`, `Tests\Unit\Exporter\Csv\CsvExporterTest::testPublishesNothingWhenTheDestinationRefusesTheFinalStep`, `Tests\Integration\CsvArtifactTest::testARefusedPublicationLeavesNoArtifactAndRaisesATypedFailure`, `Tests\Contract\FileStoreContractTest::testEveryStoreAcceptsASequentialWrite` |
| BR-11 | Duration, rows, bytes and stages are measurable and carry no report data | `Tests\Unit\ReportServiceTest::testExportsAReportAndReportsWhatItCost`, `Tests\Unit\Diagnostics\StageTimerTest::testAStageDurationIsMeasuredInSeconds`, `Tests\Unit\Exception\ContextTest::testMasksSecretLookingKeys`, `Tests\Unit\Exception\ContextTest::testReducesStructuresToTheirType` |
| BR-12 | The package targets patched PHP 8.5 and newer supported branches | `composer.json` platform pin plus the CI matrix; `tools/clean-consumer-smoke` installs the package on the runtime under test |
| BR-13 | A new report, format, formatter or store registers without editing the service | `Tests\Unit\Exporter\ExporterRegistryTest::testResolvesEveryRegisteredFormat`, `Tests\Unit\Formatter\FormatterRegistryTest::testResolvesARegisteredFormatter`, `Tests\Unit\Files\SinkFactoryTest::testAPathAndAStoreKeyBothWriteThroughAStore`, `Tests\Contract\RowSourceContractTest::testEveryFactoryOpensAFreshSinglePassStream` |
| BR-14 | Untrusted values cannot turn into spreadsheet formulas | `Tests\Unit\Exporter\CellPolicyTest::testPrefixesAValueASpreadsheetWouldEvaluate`, `Tests\Unit\Exporter\Csv\CsvExporterTest::testSanitizesFormulaValuesInRowsAndNeverInHeaders`, `Tests\Unit\Exporter\Csv\CsvExporterTest::testWritesTheReportsOwnHeadersExactlyAsDeclared` |
| BR-15 | Every criterion has executable cases; new and changed source is fully covered | `make verify` runs the suites, `tools/check-coverage.php` gates 100 percent line coverage per file, and Infection gates 100 percent MSI and covered MSI |

| BR-16 (fixtures) | Two isolated, deterministic reference databases with independently reviewed totals | `Tests\Database\FixtureDatabaseTest::testARebuildLeavesTheSameSchemaAndTheSameTotals`, `Tests\Database\FixtureDatabaseTest::testTheOracleAgreesWithTheReviewedValues`, `Tests\Database\FixtureDatabaseTest::testTheHospitalSeedForcesTheCasesAReportMustSurvive`, `Tests\Database\FixtureDatabaseTest::testTheSchoolSeedForcesTheCasesAReportMustSurvive` |

Phases 2 to 4 extend this table as their formats, sources and engines land: BR-04, BR-06, BR-07, BR-08
and BR-09 have no implementation yet and are deliberately absent. BR-16 is covered here only for the
databases and their oracle; the finished reports themselves arrive with P3 and P4.
