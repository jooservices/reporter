# Plain PHP

The smallest real consumer: no framework, no container, one file.

```bash
composer install
mkdir -p build/examples/plain
php examples/plain-php/export.php build/examples/plain
```

It prints what it published:

```text
artifact: build/examples/plain/department-headcount.csv
bytes: 130
rows: 2
sha256: 83a3fd6ab3b955d71655a9ee3bf6bc33b32ed5eb9607912f3b4808ad36e08edb
seconds: 0.0021
```

The source is [`examples/plain-php/export.php`](../../examples/plain-php/export.php) and the report it
exports is [`examples/shared/DepartmentHeadcountReport.php`](../../examples/shared/DepartmentHeadcountReport.php).
Three things are worth noticing in it:

1. The service is built once, from registries, and then used. There is no static call and no global.
2. The request is a value: a report id, an input, a format. It could have come from a queue.
3. The result carries the checksum, so the same export twice can be compared without reading the
   file.

## The same thing as a service provider

```php
use DateTimeZone;
use JOOservices\Reporter\Exporter\ExporterRegistry;
use JOOservices\Reporter\Exporter\Format\Csv\CsvExporter;
use JOOservices\Reporter\Formatter\FormatterRegistry;
use JOOservices\Reporter\Planner;
use JOOservices\Reporter\Report\ReportRegistry;
use JOOservices\Reporter\ReportService;

function reporter(array $reports, array $formatters = []): ReportService
{
    $registry = new FormatterRegistry($formatters);

    return new ReportService(
        new Planner(
            new ReportRegistry($reports),
            new ExporterRegistry([new CsvExporter()]),
            $registry,
            new DateTimeZone('Asia/Ho_Chi_Minh'),
        ),
        $registry,
    );
}
```

Everything a framework adds to this is lifetime management. That is why the Phalcon and the Laravel
consumers in [02-frameworks.md](02-frameworks.md) publish the same bytes as this one.
