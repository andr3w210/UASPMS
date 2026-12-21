# Receiving Workflow Redesign Implementation Plan

> **For agentic workers:** Native implementation in this chat. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Redesign Receiving encoding into a guided PO-to-delivery-to-review flow that is easier to scan and use on desktop and mobile.

**Architecture:** Keep current PHP POST contract, validation, stock updates, identity tracking, audit logging, and database model intact. Rework only the Receiving encoding presentation and client-side navigation in `spams/modules/receivings/index.php`; reuse existing PO selection data and receiving item fields.

**Tech Stack:** PHP, existing Bootstrap styles/components, vanilla JavaScript, MariaDB-backed handlers unchanged.

**Spec:** Approved three-stage flow in the user conversation: (1) choose a PO with remaining quantity and clear progress, (2) record delivery by PO line with ordered/already received/remaining quantities and progressive tracked details, (3) review totals and verification before save, then guide to IAR and RIS/PAR/ICS follow-up.

## Global Constraints

- Preserve strict request schemas, CSRF validation, role checks, and existing audit logging.
- Use existing receiving business logic and prepared statements; no schema changes.
- Equipment and semi-expendable receipt quantities remain whole units; supplies may be fractional.
- Never imply physical receipt verification solely from encoded quantities.
- Preserve access to existing receiving history and detail pages.

## Review Focus

- Empty PO list and no remaining lines: explain next step without displaying a broken form.
- Long item descriptions and many PO lines: preserve readability and allow line navigation without losing context.
- Tracked-identity lines: make per-accepted-unit requirements clear without cluttering supply entry.
- Partial delivery and reject variance: show ordered, previously accepted, remaining, delivered, accepted, and rejected distinctly.
- Small screens/keyboard users: avoid page-wide horizontal overflow and retain visible focus/labels.

---

### Task 1: PO selection

**Files:** Modify `spams/modules/receivings/index.php` PO selector markup and embedded styles.

- [x] Present status counts, search, clear PO identity, and receipt progress in a compact responsive list/detail layout.
- [x] Keep current PO selection navigation and preview behavior intact.
- [x] Keep the empty state explicit when there are no receivable POs.

### Task 2: Delivery workspace

**Files:** Modify `spams/modules/receivings/index.php` selected-PO header, receiving header, line workspace, and styles.

- [x] Establish a focused active-line navigator, improve the selected PO/header hierarchy, and retain all submitted controls and their existing names.
- [x] Keep ordered, previously received, and remaining balances adjacent to delivered/accepted/rejected inputs.
- [x] Keep condition/remarks available and progressively disclose brand/model/serial identity controls only on tracked equipment and semi-expendable lines.
- [x] Make the received date and delivery references a compact, clearly required header.

### Task 3: Review and save

**Files:** Modify `spams/modules/receivings/index.php` review section and existing client-side summaries.

- [x] Show line counts for delivery/acceptance/rejection, accepted amount, and tracked-detail readiness, plus physical-verification state before save.
- [x] Keep existing validation/confirmation gates and save POST behavior.
- [x] Retain post-save guidance to IAR, then RIS for supplies or PAR/ICS for tracked assets.

### Task 4: Validation

**Files:** No additional files.

- [x] Run PHP syntax lint on `spams/modules/receivings/index.php`.
- [x] Review editor diagnostics for the changed file; do not run tests unless requested.
- [x] Inspect the diff to ensure this is presentation/navigation only and does not change receiving persistence rules.
