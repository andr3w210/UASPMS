# Issuance Desk Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Make supply issuance easier to encode and review while preserving RIS, stock-balance, and stock-movement behavior.

**Architecture:** Keep `issuances/index.php` as the controller and transaction endpoint. Restructure its presentation into a focused issuance workspace with recipient details, searchable available supply lots, a clear selection summary, and a separate RIS history section.

**Tech Stack:** PHP, mysqli, Bootstrap, existing SPAMS CSS/JS.

**Spec:** Approved two-desk redesign: Issuance Desk for accepted consumable supply stock and RIS history; existing accounting/security behavior remains unchanged.

## Global Constraints

- Use prepared statements for SQL values; preserve strict request schemas, CSRF, roles, and audit logging.
- Preserve stock availability checks, transactional updates, movement rows, and RIS printing.
- Do not change schema or add migrations for presentation-only work.
- Do not commit or push unless separately asked.

## Review Focus

- Only eligible supply lots with positive on-hand stock are issueable.
- A quantity above on-hand remains rejected server-side.
- PO filtering, employee-to-office validation, and RIS printing remain available.
- Empty stock, long descriptions, and narrow screens have usable states.

### Task 1: Issuance workspace

**Files:**
- Modify: `spams/modules/issuances/index.php`
- Modify: `spams/assets/css/ua-theme.css` only if existing styles cannot cover the workspace.

- [x] Reorganize the encoding form into recipient/context, stock selection, and posting-summary regions without changing input names or POST handling.
- [x] Make stock search, PO filter, on-hand quantities, and empty state easier to scan; preserve existing pagination and stock groupings.
- [x] Separate posted RIS history visually and retain all existing links/actions.
- [x] Run PHP lint and inspect both desks in the authenticated browser; do not post transactions during review.
