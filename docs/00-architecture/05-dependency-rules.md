# Dependency rules

## The rule

`src/` imports no framework class and no database class. Ever. The package is a service a framework
builds, not a service that knows which framework built it.

The rule is measured, not promised:

- `Tests\Integration\CleanConsumerTest::testNoFrameworkClassIsLoadedByTheCoreService` asserts that no
  `Phalcon\` or `Illuminate\` class or interface is loaded after the service has run.
- `Tests\Smoke\ExampleConsumersTest::testThePlainConsumerLoadsNoFrameworkClass` runs the plain
  consumer in its own process and counts the framework classes it pulled in: zero.
- `tools/clean-consumer-smoke` installs the package from a scratch project through Composer and runs
  the same check there.

## What `src/` may depend on

| Allowed | Why |
|---|---|
| PHP itself, `ext-json`, `ext-mbstring` | the declared requirements |
| PSR-7, PSR-17 and PSR-18 **interfaces** | the remote PDF engine takes the consumer's client; it never creates one |
| nothing else at run time | every engine library is `require-dev` here and optional for a consumer |

`composer.json` requires `psr/http-client` as an interface package only. OpenSpout, PhpSpreadsheet,
Dompdf, Symfony HTTP Client, Nyholm PSR-7, Phalcon and Illuminate Container are all `require-dev`:
they exist so the tests can drive the real thing, and a consumer installs only what it uses.

## Direction

```text
          consumer code
                │  builds
                ▼
ReportService ──► Planner ──► registries ──► ports
     │                                         ▲
     │                                         │ implemented by
     └──────────────── diagnostics             └── consumer code, or the package's own adapters
```

Nothing inside `src/` points outwards. An adapter — `OpenSpoutEngine`, `DompdfPdfEngine`,
`GotenbergPdfEngine`, `PhpSpreadsheetTemplateEngine`, `LocalFileStore` — sits at the edge and is the
only place that names a third-party type.

## What this buys

- A consumer can use the package with no engine at all and still export CSV and JSON Lines.
- An engine can be replaced without touching a report, and a report without touching a format.
- The package can be tested without a framework, which is why the whole suite runs in a container
  with nothing but PHP, the two promised runtimes, a PostgreSQL for the reference data and a
  Chromium service for the high-fidelity PDF.
- A future consumer in another framework needs a service provider, not a fork.

## The one thing that is allowed to know everything

The examples. `examples/` is consumer code on purpose: it opens a database, builds a container, and
shows how a service provider would wire the package. PHPStan analyses `examples/shared` at level max
and only scans the entry scripts for symbols, because a framework container returns `mixed` by design
and those files are documentation, not shipped code.
