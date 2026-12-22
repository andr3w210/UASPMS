# Distribution Desk Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Make Distribution easier to navigate without changing accountability records, PAR/ICS rules, or transaction handlers.

**Architecture:** Keep `distributions/index.php` as the shared controller and preserve its existing list/create/edit endpoints. Improve the list into a clear workbench for pending property and posted documents, and retain the existing create/edit forms and print views.

**Tech Stack:** PHP, mysqli, Bootstrap, existing SPAMS CSS/JS.

**Spec:** Approved two-desk redesign: Distribution Desk for accepted tracked property, with PAR/ICS selection and posted-document history; existing accounting/security behavior remains unchanged.

## Global Constraints

- Use prepared statements for SQL values; preserve strict request schemas, CSRF, roles, and audit logging.
- Preserve active `property_thresholds` classification, property-number generation, per-unit tagging, cancellation/correction rules, and printed PAR/ICS filtering.
- Do not change schema or add migrations for presentation-only work.
- Do not commit or push unless separately asked.

## Review Focus

- Accepted equipment and semi-expendable units remain routed to PAR/ICS correctly.
- Partially distributed receiving batches still show only undistributed units in the queue.
- Long item descriptions, many records, filters, and narrow screens remain navigable.
- View/print/edit/cancel actions retain role and record safeguards.

### Task 1: Distribution list workbench

**Files:**
- Modify: `spams/modules/distributions/index.php`
- Modify: `spams/assets/css/ua-theme.css` only if existing styles cannot cover the workbench.

- [x] Add focused summary/navigation hierarchy for pending tracked units and posted records, keeping existing routes and query behavior.
- [x] Make the queue and posted-history distinction obvious and responsive; retain existing filters and bulk printing.
- [x] Confirm create/edit routes, action links, and empty states remain intact by browser inspection; run PHP lint for changed PHP.
