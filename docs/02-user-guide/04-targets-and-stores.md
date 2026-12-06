# Targets and file stores

## Three destinations

```php
use JOOservices\Reporter\Target\FileTarget;
use JOOservices\Reporter\Target\MemoryTarget;
use JOOservices\Reporter\Target\StoreTarget;
use JOOservices\Reporter\Target\StreamTarget;

$toDisk = new FileTarget('/var/reports/november.csv');
$toCaller = new StreamTarget($stream);          // the caller owns it and closes it
$toStore = new StoreTarget($store, 'reports/november.csv');
$toMemory = new MemoryTarget();                 // the bytes, in this process
```

| Target | Seekable | Published by | Use it for |
|---|---|---|---|
| `FileTarget` | yes | the package, atomically | a file on this machine |
| `StreamTarget` | only if the stream is | the caller | `php://output`, a socket, a pipe |
| `StoreTarget` | yes | your `FileStore` | object storage, a CDN, a test double |
| `MemoryTarget` | yes | the package, on completion | an HTTP download, a mail attachment, a test |

## Keeping the artifact in memory

```php
// runnable
use JOOservices\Reporter\Exporter\Format\Csv\CsvExporter;
use JOOservices\Reporter\ExportRequest;
use JOOservices\Reporter\Format;
use JOOservices\Reporter\Report\Column;
use JOOservices\Reporter\Report\ReportDefinition;
use JOOservices\Reporter\Report\ReportInput;
use JOOservices\Reporter\Report\ReportPlan;
use JOOservices\Reporter\Report\Source\ArrayRowSourceFactory;
use JOOservices\Reporter\Reporter;
use JOOservices\Reporter\Target\MemoryTarget;

final class Visits implements ReportDefinition
{
    public function id(): string
    {
        return 'visits';
    }

    public function plan(ReportInput $input): ReportPlan
    {
        return new ReportPlan($this->id(), [new Column('clinic', 'Clinic')], new ArrayRowSourceFactory($input->rows()));
    }
}

$service = Reporter::create()->withReport(new Visits())->withExporter(new CsvExporter())->build();

$target = new MemoryTarget();
$result = $service->export(
    new ExportRequest('visits', ReportInput::ofRows([['clinic' => 'Clinic A']]), Format::CSV),
    $target,
);

echo $target->artifact();                  // the complete artifact, as a string
printf("%d bytes, sha256 %s\n", $result->file->bytes, (string) $result->file->checksum);
```

It follows the same rule as every other destination: nothing is readable until the export finished,
and a failed export leaves nothing. `hasArtifact()` answers whether there is anything to read;
`artifact()` on an export that failed is a `StoreException`, not a partial document.

The whole artifact is held in memory, so this is for what a person downloads, not for the
million-row export — that one belongs in a file or in a stream the caller owns.

A format that must seek — every spreadsheet and every PDF — refuses a non-seekable stream before the
row source opens.

## Publication is atomic

`FileTarget` writes to a staged file **beside** the destination and renames it into place only when
the export is complete. A reader therefore never sees a partial artifact, and a failed export leaves
nothing behind: the staged file is removed on the way out.

The same is required of a consumer's store, and the contract suite checks it.

## Writing a store

```php
use JOOservices\Reporter\Exception\StoreException;
use JOOservices\Reporter\Files\FileResult;
use JOOservices\Reporter\Files\FileStore;

final class ObjectStore implements FileStore
{
    /** @return resource */
    public function openStream(string $key)
    {
        // A stream the export writes into. Anything here is staged, never published.
        return fopen('php://temp', 'w+b') ?: throw new StoreException('No staging stream.', ['key' => $key]);
    }

    public function commit(string $key, int $bytes, string $contentType): FileResult
    {
        // The export finished: this is the moment the artifact becomes visible.
        return new FileResult('s3://reports/' . $key, $bytes, $contentType, null);
    }

    public function publish(string $key, string $stagedPath): FileResult
    {
        // A format that laid the whole document out hands over a file instead of a stream.
        return new FileResult('s3://reports/' . $key, (int) filesize($stagedPath), 'application/pdf', null);
    }

    public function discard(string $key): void
    {
        // The export failed: leave nothing visible.
    }
}
```

The four methods are the whole contract:

| Method | When it is called | What it must guarantee |
|---|---|---|
| `openStream` | a streaming format starts | a writable stream; nothing is visible yet |
| `commit` | that export finished | the artifact becomes visible, and only now |
| `publish` | a laid-out format finished | the same, from a staged file |
| `discard` | the export failed | nothing visible is left |

`FileResult` carries the `uri` the reader should be given, the `bytes`, the `contentType` and an
optional `checksum`. The checksum is what a caller compares when the same report is exported twice.

## Reading an artifact back

Nothing in the package reads an artifact. That is deliberate: the test suite reads every format back
with an **independent** library — `fgetcsv` for CSV, `json_decode` for JSON Lines, PhpSpreadsheet for
a workbook OpenSpout wrote, poppler for a PDF — because a writer that can also read its own output
can agree with itself about a format that is wrong.
