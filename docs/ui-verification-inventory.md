# SPAMS UI Rollout Verification Inventory

**Plan:** [2026-12-16-spams-systemwide-ui.md](./superpowers/plans/2026-12-16-spams-systemwide-ui.md)
**Design:** [2026-12-16-spams-systemwide-ui-design.md](./superpowers/specs/2026-12-16-spams-systemwide-ui-design.md)
**Branch:** `agents/okay-proceed`

## Route-family coverage

This maps every user-facing module family under `spams/modules/` to the rollout checkpoint that governs its screens. Coverage is primarily representative source review and shared-renderer review; it does not claim every PHP route was opened or manually diff-reviewed.

| Route family | Representative screens | Review / disposition |
| --- | --- | --- |
| Shared shell and styles | `includes/header.php`, sidebar/topbar; `assets/css/tokens.css`, `app.css`, `ua-theme.css`, `ui-patterns.css` | Shared semantic surfaces, subtle screen cards, focus and reduced-motion tokens; UA navy/gold retained. No framework/dependency added. |
| Dashboard | `dashboard/index.php` | Queue and exceptions → key indicators → inventory → movement/distributions → recent POs → analytics. Existing role filters, values, office scope, and links retained. |
| Master data and identity | `employees/`, `suppliers/`, `offices/`, `departments/`, `funds/`, `account_codes/`, `classifications/`, `brands/`, `models/`, `locations/`, `mode_of_procurements/`, `unit_of_measures/`, `responsibility_codes/`, `categories/`, `stock_catalog/`, `users/` | Shared list/profile/form renderer and screen styles aligned. COA-sensitive standalone behavior in Classifications and Account Codes was not changed. |
| Procurement and transaction operations | `purchase_orders/`, `receivings/`, `issuances/`, `distributions/`, `transfers/` | Existing workspace patterns retained; legacy Issuances screen aligned to the shared header, detail, summary, filter, and responsive-table patterns. |
| Property and lifecycle | `property/`, `returns/`, `disposals/` | Registry, detail, count, reconciliation, return-pool, and disposal screens source-reviewed. Disposal request/draft tables use responsive frames and explicit column headers. |
| Reports and system utilities | `reports/`, `settings/`, `messages/`, `search/`, `audit_log/`, `maintenance/` | Reports hub, audit log, and maintenance already use the shared components. Search, Settings landing, and Messages were aligned. Report calculations, exports, actions, and setting semantics were not changed. |
| Trip tickets and transport | `trip_tickets/` | Ticket list/encoding, schedule, vehicle, and Fuel RIS screen spacing aligned; dense trip/vehicle tables are mobile-framed. Dedicated calendar and Fuel RIS styles retained. |
| Authentication and remaining entry routes | `auth/login.php`, `auth/forgot_password.php`, `auth/reset_password.php`, `auth/change_password.php`, `modules/index.php` | Login already uses the UA auth design; password flows now share its compact form surface. `modules/index.php` remains an intentional redirect to Dashboard/Login. |

## Print and non-screen exclusions

Official print output was not redesigned. This includes PAR/ICS and acknowledgment receipts, IAR/RIS, PTR/ITR, IIRUP/IIRUSP/WMR, property/ledger/stock cards, physical-count forms, and trip-ticket/Fuel RIS output. Mixed screen/print files were not given new print rules. Relevant print-only and action/preview endpoints were treated as exclusions from the visual screen inventory, not missed screens.

Non-screen routes such as `auth/logout.php`, `auth/keep_alive.php`, `messages/poll.php`, `messages/delete.php`, scan/quick-add helpers, and preview endpoints were not restyled. They remain covered by their calling screen/workflow; no endpoint, workflow, or permission behavior was changed.

## Verification performed

- Focused source smoke checks passed for dashboard ordering and role guards (4), shared master-data patterns (5), Issuances (5), disposal requests (5), reports/utilities (4), transport (6), and authentication (7).
- PHP syntax lint passed for every changed PHP file in its checkpoint. `git diff --check` passed at each checkpoint.
- Diff reviews were limited to screen markup/classes and screen CSS. No SQL, request schemas, CSRF checks, authorization, audit, data operations, numbering, accounting calculations, or print templates were changed.
- The authenticated live browser page `http://localhost/UASPMS/spams/dashboard/index.php` was inspected as a **baseline**. Its current 1135-pixel content width had no horizontal body overflow. It serves the original `C:\xampp\htdocs\UASPMS` checkout, not this worktree, so it does not display the pushed branch changes.
- In a follow-up live baseline check, the same original-checkout Dashboard had no horizontal document overflow at 360px, 768px, or 1280px viewport widths. These measurements do not verify the pushed worktree branch.
- The worktree URL `http://localhost/UASPMS.worktrees/okay-proceed/spams/dashboard/index.php` is routed by localhost but stops at the app environment check because this worktree has no `spams/.env` (`DB_USER` is unset). Credentials were not copied or exposed to make the worktree live.

## Historical baseline checks (2026-12-09)

The preceding version of this inventory recorded a separate authenticated baseline sweep before this worktree/branch. Those results are retained as historical evidence only; they do not verify the changes in this rollout:

- 17 routes were checked at 360, 390, 768, and 1280 CSS-pixel viewports; document width matched client width for each sampled route after four gutter corrections. Sampled: Dashboard, Purchase Orders, Receiving, Distributions, Issuances, Transfers, Disposals, Asset Registry, Inventory Count, Supply Count, Stock Card, Reports Hub, RPCI, RPCPPE, IIRUP, Supplies Ledger Card, and Semi-Expendable Physical Count.
- On Supply Count, the first 36 keyboard stops showed visible focus (including Select2 focus); no form was submitted. Count Type, Count Date, and Notes had associated labels; the warning badge contrast was recorded as 5.52:1.
- The Semi-Expendable Physical Count page showed 1,440 available rows with pagination. RPCI and IIRUP were observed in empty-result states. No print/export action was invoked during that sweep.

## Remaining runtime review

- Review the pushed branch in an authenticated app environment at desktop, tablet, and phone widths, including the Dashboard, a master-data list/form, a purchase-order or receiving workspace, Disposal Requests, Messages, Search, and Trip Schedule Calendar.
- Confirm keyboard focus and `prefers-reduced-motion`, verify Select2/dropdown/modal overlays, and review an Administrator/Supply Officer and Requesting Officer dashboard. Requesting Officer runtime data-scope review remains pending; the source guards were preserved and smoke-checked.
- Confirm official print previews in that environment. Source review found no print-template changes, but no modified worktree print preview could be rendered locally without its own environment configuration.

The above runtime items are explicitly pending; the authenticated baseline review is not presented as visual verification of this branch.
