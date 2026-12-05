# Examples

Both consumers export the same report from the same fixture, so their artifacts are identical.

```bash
composer install
mkdir -p build/examples/plain build/examples/phalcon

php examples/plain-php/export.php build/examples/plain
php examples/phalcon/export.php build/examples/phalcon

diff build/examples/plain/department-headcount.csv build/examples/phalcon/department-headcount.csv
```

Each command prints the artifact path, its size in bytes, the rows written, the sha256 of what was
published and the measured duration. The file is `department-headcount.csv` in the directory given as
the first argument; without an argument both write into the system temporary directory.

`examples/plain-php/export.php` builds the service directly. `examples/phalcon/export.php` registers
the same service in a Phalcon v6 container (`Phalcon\Di\Di`) and resolves it. Reporter's own source
imports no framework class: the smoke test `tests/Smoke/ExampleConsumersTest.php` asserts that both
artifacts match and that the plain-PHP run loads no Phalcon class at all.
