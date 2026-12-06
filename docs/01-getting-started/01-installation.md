# Installation

```bash
composer require jooservices/reporter
```

## What the package itself needs

| Requirement | Why |
|---|---|
| PHP `>=8.5.13 <9.0` | the package uses the language the matrix proves it on: patched 8.5 and 8.6 |
| `ext-json` | JSON Lines, and the diagnostics |
| `ext-mbstring` | lengths and cuts are counted in characters, never in bytes |

Nothing else. No framework, no HTTP client, no spreadsheet library, no database driver.

## What each format needs

Install only what the formats you actually use require. An engine that is missing is refused with a
typed failure naming what to install — never a fatal error.

| Format | Needs | Notes |
|---|---|---|
| CSV | nothing | streams, constant memory |
| JSON Lines | nothing | streams, constant memory |
| XLSX, ODS (streaming) | `openspout/openspout` | constant memory, documented sheet limits |
| XLSX from a designed template | `phpoffice/phpspreadsheet` | the workbook is laid out whole |
| PDF, in process | `dompdf/dompdf` | no browser, lower fidelity, fewer rows |
| PDF, high fidelity | a PSR-18 client and a reachable [Gotenberg](https://gotenberg.dev/) | Chromium renders the page |

```bash
composer require openspout/openspout          # streaming spreadsheets
composer require phpoffice/phpspreadsheet     # designed workbooks
composer require dompdf/dompdf                # in-process PDF
composer require symfony/http-client nyholm/psr7   # any PSR-18 client, for the renderer
```

The renderer is a service, not a library: the package never creates an HTTP client, it uses the one
you hand it. That is why `GotenbergPdfEngine` takes a `ClientInterface` and two PSR-17 factories.

## Verifying the install

```php
// runnable
use JOOservices\Reporter\Formatter\FormatterRegistry;

$registry = new FormatterRegistry();

echo $registry->has('anything') ? "unexpected\n" : "reporter is installed\n";
```

## Supported runtimes

Both promised runtimes run the whole gate chain in a container on every push:

| Runtime | What is proved on it |
|---|---|
| PHP 8.5.13 | every suite, 100 percent line coverage per file, 100 percent mutation score, `composer audit` |
| PHP 8.6.0 | every suite and `composer audit`; pcov 1.0.12 does not build there, so the coverage gates run on 8.5 |

`composer.json` pins `config.platform.php` to the declared floor, so the lockfile can never resolve a
dependency that needs a newer runtime than the package claims to support.
