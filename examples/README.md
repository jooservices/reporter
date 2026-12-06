# Examples

All three consumers export the same report from the same fixture, so their artifacts are identical.

```bash
composer install
mkdir -p build/examples/plain build/examples/phalcon build/examples/laravel

php examples/plain-php/export.php build/examples/plain
php examples/phalcon/export.php build/examples/phalcon
php examples/laravel/export.php build/examples/laravel

diff build/examples/plain/department-headcount.csv build/examples/phalcon/department-headcount.csv
diff build/examples/plain/department-headcount.csv build/examples/laravel/department-headcount.csv
```

Each command prints the artifact path, its size in bytes, the rows written, the sha256 of what was
published and the measured duration. The file is `department-headcount.csv` in the directory given as
the first argument; without an argument both write into the system temporary directory.

`examples/plain-php/export.php` builds the service directly. `examples/phalcon/export.php` registers
the same service in a Phalcon v6 container (`Phalcon\Di\Di`) and resolves it; `examples/laravel/export.php`
binds it in Laravel's container (`Illuminate\Container\Container`) the way a service provider would.
Reporter's own source imports no framework class: the smoke test `tests/Smoke/ExampleConsumersTest.php`
asserts that all three artifacts match and that the plain-PHP run loads neither framework.

## Phase 2: streaming from a database cursor

```bash
tools/fixtures-db reset
mkdir -p build/examples/streaming
php examples/streaming/export.php build/examples/streaming
```

The example reads the outpatient encounters of the reporting period from a PostgreSQL cursor and
writes them to CSV and to JSON Lines, one row at a time. It prints the progress the observer receives
while the rows move, then the artifact path, its size, the rows written, the sha256 of what was
published and the measured duration. Measured on this machine: 5 rows, 272 bytes as CSV and 506 bytes
as JSON Lines.

The cursor lives in `examples/shared/PdoCursorSource.php`, which is consumer code: the package itself
knows nothing about databases. `tools/benchmark-streaming 200000` measures the same path on a
generated source far larger than memory.

## Phase 3: spreadsheets from the same cursor

```bash
tools/fixtures-db reset
mkdir -p build/examples/spreadsheet
php examples/spreadsheet/export.php build/examples/spreadsheet
```

Three workbooks from one database cursor: a streaming XLSX, a streaming ODS, and the same report
filled into the designed template (`tests/Fixtures/templates/outpatient.xlsx`), which keeps its title,
styles and logo. Measured on this machine: 5 rows each, 4,641 bytes as XLSX, 2,986 bytes as ODS and
8,583 bytes as the designed workbook.

The limits of both spreadsheet paths, and the command that measured them, are in
`docs/02-user-guide/06-spreadsheet-limits.md`.

## Phase 4: the finished PDF reports

```bash
tools/fixtures-db reset
tools/gotenberg up
mkdir -p build/examples
php examples/pdf/export.php build/examples
```

It writes `clinic-outpatient.pdf` and `school-term.pdf`: the clinic's monthly outpatient report and
the school's end-of-term report, each with a full-bleed cover, a page of figures and a table that
repeats its heading on every page. Set `REPORTER_PREPARED_AT` to a fixed timestamp to reproduce the
approved documents exactly.

## Where to read more

Each example has a page in the documentation that explains what it proves:

- [plain PHP](../docs/03-examples/01-plain-php.md)
- [Phalcon and Laravel](../docs/03-examples/02-frameworks.md)
- [streaming from a database](../docs/03-examples/03-database-streaming.md)
- [the finished reports](../docs/03-examples/04-finished-reports.md)
