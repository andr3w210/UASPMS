# PAR/ICS XLSX Export Implementation Plan

**Goal:** Add downloadable `.xlsx` form-layout exports for PAR and ICS.

**Architecture:** Reuse the existing distribution query and selected form view. Add a minimal OOXML writer to the shared export helper using PHP ZipArchive, then build worksheet matrices in the existing PAR and ICS routes.

**Tech Stack:** PHP, mysqli, ZipArchive, SpreadsheetML (OOXML).

**Spec:** [2026-12-15-par-ics-xlsx-export-design.md](../specs/2026-12-15-par-ics-xlsx-export-design.md)

## Constraints

- Export only the distributed rows already loaded by each print page.
- Preserve long/short and grouped/detailed form choices and detail-only scope.
- No database changes or new dependencies.
- Keep text as text and costs/quantities numeric.

## Review focus

- Text beginning with `=` remains literal text, not an Excel formula.
- Quotes, ampersands, and non-ASCII names are valid worksheet text.
- Empty rows and signatory/date lines remain present in the workbook.
- Missing ZipArchive fails with a clear error before output headers.

### Task 1: Shared XLSX writer

**Files:** Modify `spams/app/helpers/export.php`.

- [ ] Add a matrix-based OOXML writer using inline strings, numeric cells, widths, and safe XML escaping.
- [ ] Fail clearly when ZipArchive/temp-file creation fails; emit standard XLSX download headers only after workbook creation succeeds.

### Task 2: PAR and ICS form export

**Files:** Modify `spams/modules/distributions/par.php` and `spams/modules/distributions/ics.php`.

- [ ] When `export=xlsx`, construct the selected form matrix from the existing `$printItems` and metadata/signatory values, then call the shared writer.
- [ ] Add an `Export .xlsx` control that preserves distribution/detail, format, and view mode.
- [ ] Run PHP lint on all changed PHP files and inspect the diff.
