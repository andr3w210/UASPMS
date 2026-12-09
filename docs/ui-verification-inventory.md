# UI verification inventory — 2026-12-09

This is a static inventory plus a focused authenticated browser check. It is not a complete WCAG audit or a review of every page's visual design.

## Static inventory

Scope: all PHP files under `spams/modules/` (156 files). Counts below are source-markup matches; print templates, generated/conditional markup, and multiple states may make counts differ from rendered elements.

| Item | Count |
|---|---:|
| Inline `style=` attributes | 335 across 36 files |
| `<style>` blocks | 49 across 48 files |
| Forms | 198 |
| Tables | 173 |
| Header cells with `scope` | 70 |
| `.table-responsive` wrappers | 77 |

The largest inline-style concentrations are standalone PAR/ICS and consolidated print documents, distribution workspace screens, PO creation, and receipt/issuance print views. Preserve print-specific layout while working through these; this audit did not mechanically convert inline styles.

Current shared helper call sites in module source:

| Helper | Calls |
|---|---:|
| `operational_status_badge()` | 11 |
| `render_field_errors()` | 8 |
| `render_table_empty_state()` | 3 |

These counts identify adoption sites, not defects by themselves. Forms and tables need contextual review before replacing local markup. The layout scanner separately reports no unclassified module UI pages and no direct NiceAdmin references in scanned PHP.

## Rendered checks

- Authenticated responsive sweep: 17 routes at 360, 390, 768, and 1280 CSS-pixel viewports; `documentElement.scrollWidth` matched `clientWidth` for each checked route after the four gutter corrections. Routes: dashboard, Purchase Orders, Receiving, Distributions, Issuances, Transfers, Disposals, Asset Registry, Inventory Count, Supply Count, Stock Card, Reports hub, RPCI, RPCPPE, IIRUP, Supplies Ledger Card, and Semi-Expendable Physical Count. (Dashboard and Registry were included in the earlier same-day sweep; the other 15 were rechecked in the current sweep.)
- Keyboard traversal on Supply Count: first 36 Tab stops showed a visible outline or Select2's native focus ring; no form was submitted.
- Supply Count fields Count Type, Count Date, and Notes have associated labels. Its visible warning badge measured 5.52:1 text/background contrast after the theme override.
- The Semi-Expendable Physical Count page rendered populated data (1,440 rows available, paginated); no print or export action was invoked. RPCI and IIRUP were separately observed with empty result states in the current continuation.

## Remaining UI work

- Review and reduce inline styles selectively; keep print/document-specific rules intact.
- Review helper adoption where contextual markup warrants it; do not change forms/tables solely to increase counts.
- Validate role-specific pages, all print/export output, and remaining authenticated routes in representative workflows. This pass did not exercise state-changing actions or every viewport/page combination.
- Resolve missing source values and Accounting-approved template questions before calling report layouts COA-conformant.
