# The finished reports

Two complete documents, built from the reference databases, as a reader receives them: the clinic's
monthly outpatient report and the school's end-of-term report.

```bash
tools/fixtures-db reset       # the reference databases
tools/gotenberg up            # the pinned Chromium renderer
mkdir -p build/examples
php examples/pdf/export.php build/examples
```

```text
clinic-outpatient  build/examples/clinic-outpatient.pdf (56996 bytes, 5 rows, gotenberg, 0.714 s)
school-term        build/examples/school-term.pdf (58004 bytes, 2 rows, gotenberg, 0.697 s)
```

Set `REPORTER_PREPARED_AT=2026-12-06T09:00:00+07:00` to reproduce the approved documents exactly;
without it the report is dated now, as a real one would be.

## What is in each document

| Page | What it carries |
|---|---|
| Cover | full-bleed artwork, the institution's mark once, the title, the period, who prepared it, when, and the confidentiality line |
| Figures | the measures of the period, each read from the database with the query an analyst would write |
| Table | one row per encounter or per class, with the heading repeating on every page it runs over |
| Foot | the method note: what is counted, in which timezone, and what is excluded |

The source is [`examples/pdf/export.php`](../../examples/pdf/export.php); the reports are
[`ClinicOutpatientReport`](../../examples/shared/ClinicOutpatientReport.php) and
[`SchoolTermReport`](../../examples/shared/SchoolTermReport.php), and the templates are in
[`examples/pdf/templates`](../../examples/pdf/templates).

## Every figure is checked against an oracle

Not one number in those documents is a number typed into a test. Each fixture database ships a
reviewed SQL oracle, computed independently of the package, and
`Tests\Database\FinalReportTest` compares the extracted text of the finished PDF with it: the
encounters of the period, the services performed, the net amount per payer, the attendance, the
grade averages, the billed and paid totals.

The same test also asserts what a reader would notice immediately:

- the document is A4 and has a cover,
- every font is embedded, so nothing is substituted on another machine,
- the cover carries its artwork and its mark at print resolution,
- no placeholder wording survives anywhere — no `lorem`, no `TODO`, no `n/a`.

## And against an approved appearance

A PDF has no stable bytes to compare: it carries a creation date and object ids that change on every
render. What is approved instead is everything a reader perceives, recorded by
`tools/build-golden-pdf`: the page count, the paper size, the embedded fonts, the placed images and
the text of every page. `tools/build-cover-snapshots` adds a reviewable image of each cover,
rasterized at 300 dpi.

Both are checked on every runtime and in `make verify`. When a change is deliberate, the record is
regenerated and the difference is reviewed like any other change.

## One report, three formats, one answer

`Tests\Database\CrossFormatAgreementTest` exports the clinic report to CSV, to a workbook and to the
finished PDF from the same plan, and asserts the three agree with each other and that the amounts
add up to what the database holds. A format that rounds, formats or drops a value differently from
its siblings fails there.
