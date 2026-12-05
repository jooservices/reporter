# Languages the artifacts are proved against

Every format is tested with the same set of scripts, because a report that loses a diacritic, reverses
a right-to-left label or drops a combining mark is wrong even when the numbers are right. The data
lives in `tests/Support/Languages.php` and is used by the CSV, JSON Lines, spreadsheet, golden and PDF
fixtures alike.

| Tag | Script | Why it is in the set |
|---|---|---|
| en | Latin, no diacritics | the baseline |
| vi | Latin with stacked diacritics | one character can carry two marks; a byte-wise cut breaks it |
| zh-Hans | Simplified Chinese | wide characters, no spaces between words |
| zh-Hant | Traditional Chinese | different code points for the same words as zh-Hans |
| ja | Japanese | kanji, hiragana, katakana and a full-width bracket in one label |
| ko | Korean | Hangul syllables composed from jamo |
| ar | Arabic | right to left, and letters that change shape by position |
| he | Hebrew | right to left, with no shaping |
| th | Thai | no word spaces and combining vowel and tone marks above and below |
| hi | Devanagari | conjuncts and a headline that joins characters |
| ru | Cyrillic | a non-Latin alphabet that is still alphabetic |
| el | Greek | an alphabet with its own accents |

## What is proved, and where

- `Tests\Integration\MultilingualArtifactTest` exports every row to CSV, JSON Lines, XLSX and ODS and
  reads each artifact back: the label, the note, the number and the amount must come back identical.
  JSON Lines is additionally checked to carry the real bytes rather than `\uXXXX` escapes.
- `tests/Fixtures/golden/spreadsheets.json` records every cell of both spreadsheet formats for the
  whole set, with the data type an independent reader sees. `tools/build-golden-fixtures check` is part
  of the gate chain.
- `Tests\Render\RendererServiceTest` renders `tests/Fixtures/render/sample.html` through the PDF
  renderer and extracts the text: every script above must be found in the PDF, which is how a missing
  font is caught. The renderer image installs DejaVu, Liberation, Noto core and Noto CJK for that
  reason.

## Cutting text

Lengths are counted in characters, never in bytes: the Thai label is 14 characters in 42 bytes and the
Arabic one 21 characters in 40 bytes, so a byte-wise limit would cut both mid-character. The sheet-name
limit and the cell-length limit both use `mb_` functions.
