# Disposal Request Drafts Implementation Plan

> **For agentic workers:** Inline execution was requested; implement the tasks in order in this session.

**Goal:** Allow Supply users to save a disposal request draft and add or remove eligible return-pool items one at a time before submitting for paper approval.

**Architecture:** Extend the existing `disposal_requests` lifecycle with a `draft` state and use its existing item association table to persist selections. Draft detail actions operate on one item per request and submission revalidates the complete set before moving it into the existing approval gate.

**Tech Stack:** Plain PHP, mysqli, MariaDB, numbered SQL migrations, existing request-schema/CSRF/role/audit helpers, Bootstrap UI.

**Spec:** `docs/superpowers/specs/2026-12-15-disposal-request-drafts-design.md`

## Global Constraints

- Use prepared statements for SQL values; preserve strict request schemas, CSRF, role checks, audit logging, and transactions.
- Add migration 139; do not edit applied migration 138.
- Draft items remain eligible in Return Pool; only pending/approved requests hold them.
- IIRUP is equipment-only, IIRUSP semi-expendable-only, and WMR may include either.
- Preserve existing approval and disposal-posting gates.

## Review Focus

- Stale or already-held returns at submit time: reject transactionally without partial status changes.
- Duplicate add, wrong form type, empty submit, and invalid IDs: reject safely.
- Draft owner versus Administrator access: only owner/Admin can modify or cancel draft.
- Existing pending/approved/rejected/cancelled request behavior: unchanged.
- Refresh and reopening detail: request and item list reload from database.

### Task 1: Draft schema migration

**Files:** Create `database/139_disposal_request_drafts.sql`.

- [x] Add `draft` to the request status enum and add a `draft` item status so saved draft associations are not mislabeled pending disposal.
- [ ] Keep migration repeatable and compatible with existing rows.

### Task 2: Draft lifecycle handlers

**Files:** Modify `spams/modules/disposals/requests.php`.

- [x] Add strict-schema/CSRF-protected actions to create a draft, add one eligible item, remove one item, submit a draft, and cancel a draft.
- [x] Persist one item per add action; enforce request owner/Admin for all draft mutations.
- [x] On submit, transactionally revalidate all items, form compatibility, and conflicts with pending/approved requests; reject empty or stale drafts, otherwise set item status to `pending_disposal` and request status to `pending_approval`.
- [x] Keep draft rows out of request print/approval/post-disposal actions.

### Task 3: Draft UI and resume flow

**Files:** Modify `spams/modules/disposals/requests.php`.

- [x] Replace direct creation with a form-type draft creator and list drafts in Recent Requests.
- [x] Draft detail shows saved items, a one-item add control sourced from eligible Return Pool assets, remove controls, and Submit/Cancel actions.
- [x] Refresh/reopen retains request and item selections; draft-associated items remain available in Return Pool.
- [x] Keep existing submitted request detail, printing, approval, cancellation, and posting UI behavior.

### Task 4: Verify migration and page behavior

**Files:** No additional files.

- [x] Run PHP syntax lint for all changed PHP files and `git diff --check`.
- [x] Apply migration 139 to the local SPAMS database.
- [ ] Browser page load is verified. Draft lifecycle actions require operational returned items; no live disposal request was created during validation.

