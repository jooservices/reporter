# Phalcon and Laravel

The same report, the same bytes, through two containers that share nothing.

```bash
mkdir -p build/examples/plain build/examples/phalcon build/examples/laravel
php examples/plain-php/export.php build/examples/plain
php examples/phalcon/export.php build/examples/phalcon
php examples/laravel/export.php build/examples/laravel

diff build/examples/plain/department-headcount.csv build/examples/phalcon/department-headcount.csv
diff build/examples/plain/department-headcount.csv build/examples/laravel/department-headcount.csv
```

Both `diff` calls print nothing, and `Tests\Smoke\ExampleConsumersTest` asserts it on every run: the
three artifacts are identical byte for byte and share one sha256.

## Phalcon v6

[`examples/phalcon/export.php`](../../examples/phalcon/export.php) registers the service in
`Phalcon\Di\Di`:

```php
use Phalcon\Di\Di;

$container = new Di();

// Phalcon v6 binds the container to a service closure, so these closures are not static:
// a static closure cannot be bound, and Phalcon then fails to resolve the service.
$container->setShared('reporter.formatters', fn (): FormatterRegistry => new FormatterRegistry());

$container->setShared('reporter', function () use ($container): ReportService {
    $formatters = $container->get('reporter.formatters');

    return new ReportService(
        new Planner(
            new ReportRegistry([new DepartmentHeadcountReport()]),
            new ExporterRegistry([new CsvExporter()]),
            $formatters,
            new DateTimeZone('Asia/Ho_Chi_Minh'),
        ),
        $formatters,
    );
});
```

## Laravel

[`examples/laravel/export.php`](../../examples/laravel/export.php) binds it the way a service
provider would:

```php
use Illuminate\Container\Container;
use JOOservices\Reporter\Formatter\FormatterRegistry;
use JOOservices\Reporter\ReportService;

$container = new Container();

$container->singleton(FormatterRegistry::class, static fn (): FormatterRegistry => new FormatterRegistry());

$container->singleton(ReportService::class, static function (Container $container): ReportService {
    $formatters = $container->make(FormatterRegistry::class);

    return new ReportService(
        new Planner(
            new ReportRegistry([new DepartmentHeadcountReport()]),
            new ExporterRegistry([new CsvExporter()]),
            $formatters,
            new DateTimeZone('Asia/Ho_Chi_Minh'),
        ),
        $formatters,
    );
});

$service = $container->make(ReportService::class);
```

In a real application that goes in a `ServiceProvider::register()`, and the reports come from
configuration. Nothing else changes.

## What this proves

The package carries no framework knowledge: `Tests\Integration\CleanConsumerTest` asserts that
running the service loads no `Phalcon\` and no `Illuminate\` class, and the plain consumer is run in
its own process to count them. See
[dependency rules](../00-architecture/05-dependency-rules.md).
