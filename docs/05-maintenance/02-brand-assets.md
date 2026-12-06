# Brand assets of the two fictional institutions

The reference reports belong to two institutions that do not exist: a clinic and a school. Their visual
identity is drawn by `tools/build-brand-assets`, from geometry alone, so the provenance of every pixel
is that script and nothing third-party is committed.

| Asset | Size | Used for |
|---|---|---|
| `tests/Fixtures/brand/hospital-logo.png` | 512×512, transparent | the clinic's mark on covers and in workbook templates |
| `tests/Fixtures/brand/hospital-cover.png` | 1240×1754 (A4 at 150 dpi) | the full-bleed background of the outpatient report's cover |
| `tests/Fixtures/brand/school-logo.png` | 512×512, transparent | the school's mark |
| `tests/Fixtures/brand/school-cover.png` | 1240×1754 (A4 at 150 dpi) | the full-bleed background of the term report's cover |

## Provenance and rights

Drawn with PHP's GD from circles and rectangles alone, by `tools/brand-assets.php`. There is no
external input at all: no font, no photograph, no icon set, and no logo or trademark of any real
organisation. Neither mark is presented as JOOservices branding.

A cover carries **no text**. Every word a reader sees on a cover is written once, by the report
template, which already knows the institution, the period, the author and the timestamp. Artwork that
carried its own title repeated what the template writes, and nothing could keep the two in step;
`Tests\Unit\BrandAssetsTest::testACoverCarriesNoTextOfItsOwn` measures the detail in the artwork and
fails if text returns (measured: 150.0 with the old lettering, 4.0 without it, over the band).

## What they must prove

- `Phòng khám Đa khoa An Khang` and `Trường THPT Nguyễn Hiền` are fictional names, written by the
  template with Vietnamese diacritics, so a cover that loses a diacritic or substitutes a font is
  visible in the rendered PDF.
- The marks are transparent PNGs, so a renderer that flattens transparency onto the wrong background
  shows it.
- A4 at 150 dpi keeps the files small enough to commit while staying print-capable; the cover is
  placed by the PDF template at full page width.

Regenerate with `tools/build-brand-assets`. The files are committed because the tests compare against
them; a change in the artwork is a visible change in the golden PDFs and must be reviewed as such.
