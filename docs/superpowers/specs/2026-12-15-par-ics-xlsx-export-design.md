# PAR/ICS XLSX Export Design

## Intent

Allow authorized users to download the current PAR or ICS distribution as a genuine `.xlsx` workbook that can be edited and printed in the familiar form layout. This does not change the saved distribution data.

## Approach

- **Itemized spreadsheet.** One row per distributed asset/detail. It is convenient to filter but does not resemble the official form.
- **Selected: printed-form layout.** Recreate the PAR or ICS structure in worksheet cells, including form metadata, the current grouped/detailed item presentation, signature blocks, and page setup. This is easier to edit/print as a form, though less convenient for sorting/filtering.

Add an `Export .xlsx` action beside Print on the PAR and ICS pages. Export their current distribution using the selected long/short and grouped/detailed options; if opened for a single detail, include only that detail. Generate a valid Office Open XML workbook using the already available PHP `ZipArchive`; do not mislabel the existing tab-delimited `.xls` export as `.xlsx` or add a dependency.

## Scope and constraints

- Keep the existing print/PAR/ICS behavior unchanged.
- Export only distributed item details already used by the current document; retain the form's blank sign/date fields for completion.
- Preserve numeric quantity and cost cells; store identifiers and text as strings.
- Include a clear failure response if XLSX generation is unavailable or fails.
- No schema or migration changes.

## Acceptance

- Both PAR and ICS pages provide an `.xlsx` download for the current distribution.
- Workbook opens as XLSX and follows the selected form view with its relevant item rows, identity fields, and signature areas.
- A detail-specific document exports only that detail; full documents export all distributed details.
