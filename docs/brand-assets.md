# Brand assets of the two fictional institutions

The reference reports belong to two institutions that do not exist: a clinic and a school. Their visual
identity is drawn by `tools/build-brand-assets`, from geometry and a text label, so the provenance of
every pixel is that script and nothing third-party is committed.

| Asset | Size | Used for |
|---|---|---|
| `tests/Fixtures/brand/hospital-logo.png` | 512×512, transparent | the clinic's mark on covers and in workbook templates |
| `tests/Fixtures/brand/hospital-cover.png` | 1240×1754 (A4 at 150 dpi) | the cover page of the outpatient report |
| `tests/Fixtures/brand/school-logo.png` | 512×512, transparent | the school's mark |
| `tests/Fixtures/brand/school-cover.png` | 1240×1754 (A4 at 150 dpi) | the cover page of the term report |

## Provenance and rights

Drawn with PHP's GD from circles, rectangles and one text label each; the only external input is the
DejaVu Sans Bold font file on the build machine, used to render the label into the image. DejaVu is
distributed under the Bitstream Vera licence, which permits this use. No logo, photograph, icon set or
trademark of any real organisation is used, and neither mark is presented as JOOservices branding.

## What they must prove

- `Phòng khám Đa khoa An Khang` and `Trường THPT Nguyễn Hiền` are fictional names written with
  Vietnamese diacritics, so a cover that loses a diacritic or substitutes a font is visible.
- The marks are transparent PNGs, so a renderer that flattens transparency onto the wrong background
  shows it.
- A4 at 150 dpi keeps the files small enough to commit while staying print-capable; the cover is
  placed by the PDF template at full page width.

Regenerate with `tools/build-brand-assets`. The files are committed because the tests compare against
them; a change in the artwork is a visible change in the golden PDFs and must be reviewed as such.
