# Notification Hardening Plan

**Goal:** Secure email delivery and make PO, pickup-email, and trip-ticket SMS notifications deduplicated, retryable, and visibly report failures.

**Architecture:** Add an idempotent main-database notification outbox for PO and distribution notices. The existing scheduled CLI worker drains it; distribution notices are enqueued in the distribution transaction and attempted immediately after commit. Trip-ticket SMS remains in its separate database queue and retries failed acknowledgements up to its existing three-attempt limit. SMTP supports explicit TLS or implicit SSL only.

**Tech stack:** Existing PHP/mysqli, MariaDB, authenticated SMS gateway, numbered SQL migrations.

**Approved scope:** All five findings from the notification audit. Preserve the existing navigation edit and all notification recipient, timing, and role behavior except the clarified PO master-toggle label.

**Tasks:**

1. Add the main-database outbox schema and claim/send/ack helper; fail closed for unsupported or absent SMTP encryption.
2. Queue PO email/SMS alerts idempotently, retain legacy sent records as historical deduplication, and drain/retry jobs in the scheduled CLI worker.
3. Enqueue office pickup notices within the distribution transaction, attempt after commit, and show a warning when delivery is queued for retry or cannot be queued.
4. Requeue failed trip SMS acknowledgements until the existing three-attempt limit; clarify the PO notification switch label.

**Constraints:** Prepared statements; preserve CSRF, role checks, distribution transaction/audit behavior, and existing migrations/data. No real email or SMS sends during verification. Add no automated tests and run none (per session instruction); verify PHP syntax and inspect the complete diff.

**Review focus:** Concurrent scheduler runs; pre-migration sent rows; crash/expired lease handling; SMTP downgrade or unsupported encryption values; distribution commit succeeding while notification delivery fails; terminal SMS retry limit.
