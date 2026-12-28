# App-Wide Workbench and Dashboard Design

## Intent

Give SPAMS a coherent, easier-to-scan experience across its modules and make the dashboard a useful starting point for daily work. Staff should see the next action and the most relevant records before secondary details, without changing business rules or removing familiar functionality.

## Goals

- Establish a shared visual language for page headers, cards, forms, tables, filters, and action controls across the application.
- Redesign the dashboard around actionable queues, clear role-scoped summaries, and direct links into the relevant workflows.
- Align major operation workbenches and master-data list/form/profile pages with the Asset Registry’s cleaner hierarchy.
- Preserve every existing route, request field, permission check, query scope, export, and record action.
- Keep printed documents and report output layouts optimized for their formal paper formats.

## Non-goals

- No changes to business workflows, calculations, accounting classifications, access policy, data schemas, or notification behavior.
- No database migrations or new frontend dependencies.
- No forced redesign of print templates, external trip-ticket workflows, or standalone authentication screens.

## Design

Use the existing Bootstrap/Tabler shell, shared CSS tokens, navigation, and `master_data` renderer. Create one scoped, app-wide polish layer for consistent spacing, typography, cards, forms, tables, focus/hover states, and responsive overflow. Keep component-specific workbench styling scoped to the module body class.

The dashboard should have one welcoming page heading and a strong top section with role-aware quick actions. Follow it with a compact “Needs attention” queue and count summary, then inventory/accountability and movement panels, and finally analytics. Preserve the current role filtering and data calculations; only reorganize presentation and improve labels, hierarchy, and responsive behavior.

Major workflows (Purchase Orders, Receiving, Distribution, Issuances, Asset Registry) retain task-specific workbench layouts but use common spacing, typography, buttons, and table conventions. Master-data pages continue to use the shared renderer, with consistent list/form/profile presentation. Supporting operational screens use shared component styling; print and generated-document pages retain their output-first presentation.

## Approaches considered

1. Rebuild every route individually. This offers maximum page-specific freedom but duplicates patterns and raises regression risk across dozens of screens.
2. Apply only a global color/font refresh. This is low-risk but does not materially improve information hierarchy or dashboard usefulness.
3. Combine a shared component layer with focused dashboard and workbench updates. This is the selected approach because it reaches the whole application while preserving each workflow’s existing structure and behavior.

## Constraints

- Prepared SQL, strict request schemas, CSRF, RBAC, audit logging, and all existing action contracts remain untouched.
- Reuse current tokens and dependencies; avoid a parallel design system.
- Preserve distinct COA-sensitive classifications and accounting information presentation.
- Keep keyboard focus visible, controls labeled, and small-screen tables usable within their own scroll regions.
- Do not alter `.vscode/settings.json` or unrelated local configuration.

## Acceptance

- Dashboard has one clear heading and a distinct actionable-first hierarchy, remains role-scoped, and retains all current links and data.
- Core workflow and master-data pages share consistent page spacing, controls, tables, and responsive card treatment without repeated page titles.
- Forms and record actions remain functional and visually discoverable at desktop and narrow viewport widths.
- Print/document layouts remain unchanged.
- PHP syntax checks pass on changed PHP pages; review the dashboard and representative list/form pages in the browser without mutating operational records.
