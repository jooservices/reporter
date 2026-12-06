# Security policy

## Supported versions

The latest release of `jooservices/reporter` receives security fixes. The package runs on patched PHP
8.5 and PHP 8.6; a report of a problem on an unpatched PHP build is answered with the upstream fix.

## Reporting a vulnerability

Report privately through
[GitHub Security Advisories on this repository](https://github.com/jooservices/reporter/security/advisories/new),
or by email to <admin@jooservices.com> if you cannot use GitHub. Please include the version, the PHP
runtime, the engine in use and the smallest input that reproduces the problem.

Do not open a public issue for a vulnerability.

Expect an acknowledgement within three working days and an assessment within ten. A confirmed
vulnerability is fixed on `develop`, released, and credited in the advisory unless you ask otherwise.

## What is in scope

- Anything that lets report data escape where it is written: formula injection in a spreadsheet,
  markup injection through a template, a path that writes outside the destination it was given.
- Anything that makes the package read or publish a file the caller did not name, including template
  assets and staged artifacts.
- Anything that puts a credential or report data into a diagnostic, an exception context or a log.

## What is not in scope

- A vulnerability in an optional engine (OpenSpout, PhpSpreadsheet, Dompdf, Gotenberg): report it to
  that project, and tell us if the package's own usage makes it worse.
- The reference databases, their fictional data and the example consumers: they are test material.
