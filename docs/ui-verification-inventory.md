# SPAMS UI Rollout Verification Inventory

**Plan:** [2026-12-16-spams-systemwide-ui.md](./superpowers/plans/2026-12-16-spams-systemwide-ui.md)
**Design:** [2026-12-16-spams-systemwide-ui-design.md](./superpowers/specs/2026-12-16-spams-systemwide-ui-design.md)
**Target branch:** `main` | **Audit worktree branch:** `ui-rollout-final-review`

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
| Trip tickets and transport | `trip_tickets/` | Ticket list/encoding, schedule, vehicle, and Fuel RIS screen spacing aligned; dense trip/vehicle tables are mobile-framed. Dedicated calendar and Fuel RIS styles retained. The schedule heading/action row now wraps on narrow viewports. |
| Authentication and remaining entry routes | `auth/login.php`, `auth/forgot_password.php`, `auth/reset_password.php`, `auth/change_password.php`, `modules/index.php` | Login already uses the UA auth design; password flows now share its compact form surface. `modules/index.php` remains an intentional redirect to Dashboard/Login. |

## Route-level module index

The following inventory lists every PHP file under `spams/modules/` (158 route files across 31 routed module directories plus the `modules/` redirect-entry directory; `modules/index.php` is included in the 158). Route families received source/shared-renderer review; the browser checks above are representative rather than a claim that every endpoint was opened. Print documents and action/helper endpoints are identified in the exclusion section below.

| Module | PHP route files |
| --- | --- |
| `account_codes` | `view.php`, `index.php`, `form.php` |
| `audit_log` | `index.php` |
| `brands` | `view.php`, `index.php`, `form.php` |
| `categories` | `index.php` |
| `classifications` | `index.php` |
| `departments` | `view.php`, `index.php`, `form.php` |
| `disposals` | `requests.php`, `index.php` |
| `distributions` | `view.php`, `units_preview.php`, `print_history.php`, `par_office.php`, `par.php`, `index.php`, `ics_office.php`, `ics.php`, `edit.php`, `create.php`, `consolidated_print.php`, `acknowledgment_receipt.php` |
| `employees` | `view.php`, `index.php`, `form.php` |
| `funds` | `view.php`, `index.php`, `form.php` |
| module entry | `index.php` (intentional redirect) |
| `issuances` | `ris.php`, `index.php` |
| `locations` | `view.php`, `index.php`, `form.php` |
| `maintenance` | `index.php` |
| `messages` | `send.php`, `poll.php`, `index.php`, `delete.php` |
| `mode_of_procurements` | `view.php`, `index.php`, `form.php` |
| `models` | `view.php`, `index.php`, `form.php` |
| `offices` | `view.php`, `index.php`, `form.php` |
| `property` | `view.php`, `unserviceable_review.php`, `tags.php`, `supply_count_print.php`, `supply_counts.php`, `stock_card.php`, `stock_adjustments.php`, `scan.php`, `rpcppe_selection.php`, `property_card_print.php`, `property_card.php`, `par_ics_reconciliation.php`, `legacy_import.php`, `legacy_assets_quickadd.php`, `legacy_assets.php`, `ledger_card_print.php`, `inventory_reconciliation.php`, `inventory_count_print.php`, `inventory_counts.php`, `index.php`, `encode_legacy_asset.php` |
| `purchase_orders` | `view.php`, `scan_proxy.php`, `po_masterdata_quickadd.php`, `index.php`, `extensions.php`, `edit.php`, `demand_letter.php`, `create.php`, `classification_quick_add.php`, `catalog_quick_add.php` |
| `receivings` | `view.php`, `ris.php`, `po_items_preview.php`, `index.php`, `iar_po.php`, `iar.php`, `correct_receiving.php` |
| `reports` | `rpcppe.php`, `rpci.php`, `rlsddp.php`, `qr_printing.php`, `property_return_slip.php`, `index.php`, `iirusp.php`, `iirup.php`, `accountability_by_office.php`, `semi_registry.php`, `semi_physical_count.php`, `semi_issued_report.php`, `rsmi.php`, `rpcppe_batches.php`, `semi_rrsp.php`, `semi_rlsddp.php`, `semi_unserviceable.php`, `supplies_ledger_card.php`, `wmr.php` |
| `responsibility_codes` | `view.php`, `index.php`, `form.php` |
| `returns` | `index.php` |
| `search` | `index.php` |
| `settings` | `access_urls_public.php`, `change_password.php`, `index.php`, `database_tools.php`, `profile.php`, `purchase_order_notifications.php`, `inventory_report_signatories.php`, `ris_approver.php`, `upload_storage.php`, `university_president.php`, `thresholds_edit.php`, `system_access.php`, `thresholds.php`, `thresholds_delete.php` |
| `stock_catalog` | `index.php` |
| `suppliers` | `view.php`, `monitoring_calendar.php`, `index.php`, `form.php` |
| `transfers` | `view.php`, `ptr.php`, `itr.php`, `index.php` |
| `trip_tickets` | `view.php`, `vehicles.php`, `sms_gateway_claim.php`, `sms_gateway_bootstrap.php`, `sms_gateway_ack.php`, `schedules.php`, `print.php`, `monthly_report.php`, `index.php`, `fuel_ris_report.php`, `fuel_ris_create.php`, `fuel_ris.php`, `fuel_consumption_report.php`, `create.php`, `complete.php`, `annual_fuel_consumption_summary.php` |
| `unit_of_measures` | `view.php`, `index.php`, `form.php` |
| `users` | `view.php`, `index.php` |

Entry routes outside `modules/`: `index.php`, `dashboard/index.php`, `auth/change_password.php`, `auth/forgot_password.php`, `auth/keep_alive.php`, `auth/login.php`, `auth/logout.php`, `auth/reset_password.php`, `errors/404.php`, and `errors/500.php`. Shared includes, app configuration/helpers, and CLI scripts are implementation/support files, not user-facing screens.


## Print and non-screen exclusions

Official print output was not redesigned. This includes PAR/ICS and acknowledgment receipts, IAR/RIS, PTR/ITR, IIRUP/IIRUSP/WMR, property/ledger/stock cards, physical-count forms, and trip-ticket/Fuel RIS output. Mixed screen/print files were not given new print rules. Relevant print-only and action/preview endpoints were treated as exclusions from the visual screen inventory, not missed screens.

Non-screen routes such as `auth/logout.php`, `auth/keep_alive.php`, `messages/send.php`, `messages/poll.php`, `messages/delete.php`, PO quick-add/scan helpers, property import/scan helpers, threshold deletion, and trip-ticket SMS gateway/claim endpoints were not restyled. They remain covered by their calling screen/workflow; no endpoint, workflow, or permission behavior was changed.

Explicit print or mixed print/screen routes retained their existing output: `distributions/{acknowledgment_receipt,consolidated_print,ics,ics_office,par,par_office,units_preview}.php`; `issuances/ris.php`; `receivings/{iar,iar_po,ris}.php`; `transfers/{itr,ptr}.php`; `property/{inventory_count_print,ledger_card_print,property_card_print,supply_count_print}.php`; `trip_tickets/print.php`; and the official report pages under `reports/`. No print-template CSS or form layout was redesigned by the system-wide UI work.

## Verification performed

- Focused source smoke checks passed for dashboard ordering and role guards (4), shared master-data patterns (5), Issuances (5), disposal requests (5), reports/utilities (4), transport (6), and authentication (7).
- PHP syntax lint passed for every changed PHP file in its checkpoint. `git diff --check` passed at each checkpoint.
- A 360px browser assertion reproduced Trip Schedule Calendar overflow before the fix (document scroll width 372px against a 345px client width). Wrapping the header and its action group removed it; the calendar now passes overflow checks at 360px, 768px, and 1280px.
- UI rollout diff reviews were limited to screen markup/classes and screen CSS. No SQL, request schemas, CSRF checks, authorization, audit, data operations, numbering, or accounting calculations were changed by the rollout. The later, separately requested updates in commit `d63e0a7` add the PO/supplier/amount to acknowledgment receipts and adjust IIRUP print layout; those are outside the UI-only rollout scope.
- The authenticated Administrator session reviewed the pushed worktree Dashboard, Employees list and blank Add Employee form, Purchase Orders list, Receiving, Disposal Requests, Global Search, and Trip Schedule Calendar at 360px, 768px, and 1280px. All had no horizontal document overflow after the calendar-header correction below.
- On the Dashboard, the first four keyboard stops showed visible `:focus-visible` outlines (2px on links). With reduced motion emulated, dashboard metric transitions and animations computed to `0s`. On Employees, the Office Select2 menu opened at 360px and remained within the viewport (279px wide).
- On Employees at 360px, the Actions dropdown opened with View Profile, Edit, and Deactivate; its 178px menu stayed within the 345px client viewport. No action was selected.
- After fast-forwarding the original XAMPP checkout to `main`, the live Dashboard rendered the updated “Daily operations” and “Work queue” hierarchy. All four shared versioned stylesheets (`tokens.css`, `app.css`, `ua-theme.css`, and `ui-patterns.css`) loaded.
- On the live Disposal Requests screen, document width matched client width at 360px (345px), 768px (753px), and 1280px; the request table used the responsive table frame. No actions were submitted.
- On the live Purchase Orders screen, document width matched client width at 360px (345px), 768px (753px), and 1280px. At 360px the Actions menu opened within the viewport (178px wide); no menu item was selected.
- The IIRUP preview rendered two fund-separated report sections and declared `@page{size:13in 8.5in;margin:0.25in}`. It did not load the shared screen stylesheets. This verifies the browser preview and CSS declaration, not a physical print result.
- PAR and ICS previews each loaded without shared screen stylesheets and declared 8.5 x 13 inch pages with 0.5 inch margins. Opening them created the application’s normal print-audit entries; the browser Print command was not invoked.
- An acknowledgment receipt for an active posted PAR rendered one distributed item with quantity 1, item identity fields, and the PO/supplier/amount identifier. Its print CSS declares an 8.5 x 13 inch page with 0.25 inch margins. Opening the preview created the normal print-audit entry; the browser Print command was not invoked.
- Representative authenticated list routes for 30 non-Messages module directories were opened at 360px, 768px, and 1280px (90 route/viewport checks); each returned HTTP 200 and document width matched the viewport's client width. `modules/index.php` is an intentional redirect and was covered by source review.
- A final responsive sweep found 4px overflow on Stock Catalog, Returns, Maintenance, and Audit Log at narrow widths. Root cause was Tabler's `.container-fluid` gutter (16px effective side padding) not matching `.row.g-4` (24px gutter). The shared `.page-shell` gutter now matches `1.5rem`; all four routes were rechecked with the updated worktree stylesheet at 360px, 768px, and 1280px with no document overflow.
- The worktree preview's base URL serves shared CSS from the original checkout, so final worktree CSS verification explicitly loaded the changed worktree `app.css` asset. The original checkout must be updated to the pushed `main` commit before its live URL can receive this final CSS correction.
- Messages was opened only after the Administrator header showed zero unread items. At 360px, 768px, and 1280px it returned HTTP 200 with no horizontal overflow; the General channel was empty and unread count remained zero. The New Message form was opened and closed without sending; no message was changed.
- The WMR print preview returned HTTP 200, displayed its explicit empty state, used a portrait `@page` rule, and did not load the shared screen stylesheets. Opening it created the standard print-preview audit record; the browser Print command was not invoked.
- The Trip Schedule Calendar returned HTTP 200 with no horizontal overflow at 360px, but showed `Unable to connect to the trip ticket database. Import database/081_trip_ticket_module.sql first.` The additive trip-ticket schema has since been applied and all three required tables were verified. A PHP CLI connection succeeds when `TRIP_DB_ENABLED=1` is supplied for that process; populated schedule states and browser interactions remain unverified because the worktree's local `.env` does not parse the flag as a standalone setting.
- The Vessa-inspired shared module-surface checkpoint was visually checked on Employees, Purchase Orders, Asset Registry, Disposal Requests, and Reports at 360px, 768px, and 1280px. Each route's document width matched its viewport client width. The worktree `tokens.css` and `ui-patterns.css` were explicitly loaded because the preview checkout initially serves the original checkout's versioned stylesheets. Cards computed to an 18px radius and standard buttons to 10px; the page-title entrance animation appeared with normal motion and resolved to `none` with `0s` card transitions under reduced motion. Dense tables stayed inside their responsive table frame. The new styles are `@media screen` scoped; no PHP, business logic, workflow, permission, data, or official print stylesheet changed.
- A second representative sweep with all current worktree stylesheets (`tokens.css`, `app.css`, `ui-patterns.css`) covered Employees, Purchase Orders, Receiving, Distributions, Asset Registry, Returns/Supply Pool, Disposal Requests, Reports, Settings, Messages, and Trip Schedule Calendar. Every route returned HTTP 200; document width matched the client width at 360px (345px), 768px (753px), and 1280px (1265px). The first five keyboard stops on Purchase Orders retained visible 2px focus outlines. Messages showed zero unread; no message or workflow action was submitted. Trip Schedule Calendar still displayed the local trip-database connection warning, so populated calendar states remain pending as noted below. The earlier 4px Returns/Messages drift during this sweep was from testing against the stale original `app.css`; after loading the worktree's current gutter correction, both routes passed at all widths.
- The live page `http://localhost/UASPMS/spams/dashboard/index.php` serves the original checkout, not this worktree. Its local `main` ref is behind the pushed `origin/main`; it must be fast-forwarded to the latest `main` commit before users of that URL see these final audit updates and CSS correction. The separate worktree preview remains a different checkout.
- The worktree preview uses a workstation-local, ignored `spams/.env`, which was not staged. The trip-ticket database is reachable from PHP CLI when enabled for that process, but the local browser preview remains unable to connect until its `TRIP_DB_ENABLED=1` entry is made a standalone line. No credential values were exposed or added to tracked files.

## Historical baseline checks (2026-12-09)

The preceding version of this inventory recorded a separate authenticated baseline sweep before this worktree/branch. Those results are retained as historical evidence only; they do not verify the changes in this rollout:

- 17 routes were checked at 360, 390, 768, and 1280 CSS-pixel viewports; document width matched client width for each sampled route after four gutter corrections. Sampled: Dashboard, Purchase Orders, Receiving, Distributions, Issuances, Transfers, Disposals, Asset Registry, Inventory Count, Supply Count, Stock Card, Reports Hub, RPCI, RPCPPE, IIRUP, Supplies Ledger Card, and Semi-Expendable Physical Count.
- On Supply Count, the first 36 keyboard stops showed visible focus (including Select2 focus); no form was submitted. Count Type, Count Date, and Notes had associated labels; the warning badge contrast was recorded as 5.52:1.
- The Semi-Expendable Physical Count page showed 1,440 available rows with pagination. RPCI and IIRUP were observed in empty-result states. No print/export action was invoked during that sweep.

## Remaining runtime review

- Review role-specific and remaining high-risk route interactions; the Messages screen was safely reviewed with zero unread items and an empty General channel, but no message was sent or altered.
- Review Supply Officer and Requesting Officer dashboards; only the Administrator session was available. The Users screen currently lists four accounts (two Administrators, one Supply Officer, one Transport Officer) and no Requesting Officer account. Confirm office-scoped data with a configured Requesting Officer test account and review Supply Officer dashboard with that role's session.
- Static review of the Requesting Officer dashboard confirmed it resolves `office_id` from the signed-in user and binds the dashboard metrics and recent-distribution query to that office. Runtime data-scope verification remains pending until that role/account is available.
- Review remaining official print previews requiring posted records or transaction data. IIRUP, PAR, ICS, one active PAR acknowledgment receipt, and an empty WMR preview were rendered as noted above; other record-dependent previews remain pending, and no physical print output was produced.
- Correct the local `.env` line break so `TRIP_DB_ENABLED=1` is parsed, then review populated trip-ticket schedule states and interactions in the browser. The migration is already applied and its three required tables were verified.

The remaining runtime items above are explicitly pending; the completed Administrator review is recorded separately and is not presented as a whole-project visual audit.
