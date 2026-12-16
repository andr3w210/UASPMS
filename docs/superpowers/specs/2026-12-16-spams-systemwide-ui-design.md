# SPAMS System-Wide UI Design Proposal

## Status

Proposed for review. This document describes a visual redesign only; it does not authorize changes to workflows, data, permissions, or official printed forms.

## Intent

Give SPAMS a consistent, polished, responsive interface across all modules, using the Vessa dashboard as visual inspiration for clarity, spacing, and information hierarchy. Adapt the style to a public-university supply/property system rather than copying the reference product's commerce-specific content or branding.

## Current State

- SPAMS is a plain-PHP application with a shared header, sidebar, and topbar.
- The shared header loads `app.css`, `ua-theme.css`, and `ui-patterns.css`, providing a central place for design tokens and reusable presentation rules.
- The dashboard already has role-aware operational metrics, work queues, inventory/movement summaries, and analytics. Some dashboard card motion is explicitly disabled.
- The application includes dense data tables, encoding forms, workflows, and official reports whose print layouts must remain stable.
- Existing uncommitted work is present in unrelated operational modules; implementation must preserve it.

## Goals

- Establish a shared visual language for navigation, page headings, cards, buttons, forms, tables, badges, alerts, empty states, and responsive behavior.
- Make the most important pending work and exceptions easier to notice without changing their underlying counts or access rules.
- Improve consistency and usability across all modules in incremental, reviewable batches.
- Add restrained, purposeful motion for feedback and page entry while respecting `prefers-reduced-motion`.
- Keep desktop workflows efficient and make key screens usable on tablets and phones.

## Non-Goals and Anti-Goals

- Do not copy Vessa's logo, brand, commerce labels, customer/sales concepts, or proprietary assets.
- Do not change business logic, role checks, permissions, data queries, URLs, validation, or audit behavior as part of the visual redesign.
- Do not redesign or alter official PAR, ICS, IIRUP, WMR, and other print/PDF layouts; screen-only styling must not leak into print.
- Do not use decorative animation that delays work, causes layout shifts, obscures data, loops continuously, or makes values appear to change.
- Do not replace functional, content-heavy screens with simplified mock dashboard cards.

## Approaches Considered

1. **Global shell and tokens only.** Refine the shared navigation, typography, colors, spacing, and baseline controls, leaving module layouts largely as-is. Lowest risk and fastest, but local inconsistencies remain.
2. **Phased system-wide redesign (recommended).** Establish shared tokens/components, redesign the dashboard as the visual exemplar, then apply the same components module-by-module, preserving each workflow and adapting dense forms, tables, and reports to their task. This balances consistency with operational safety.
3. **One-shot visual rewrite of every module.** Restyle all pages at once. Rejected because the number and variety of routes make regressions harder to isolate and review, especially in print-sensitive and role-specific workflows.

**Recommended approach:** option 2. This follows the user's system-wide direction while making each batch easy to compare and validate before proceeding.

## Proposed Visual Direction

- **Character:** professional, calm, institutional, and modern; retain University of Antique identity and the existing navy/blue foundation.
- **Surface:** clear page canvas, white content surfaces, restrained borders/shadows, consistent corner radii, and purposeful whitespace.
- **Hierarchy:** strong page title and context; one primary action per page; secondary actions grouped; status and exceptions visibly distinct.
- **Navigation:** retain the current shared sidebar/topbar structure; clarify active state, grouping, labels, and responsive collapse rather than replacing the information architecture.
- **Data density:** use compact but readable table rows for operational work; use consistent headers, filters, status badges, empty states, and action placement.
- **Forms:** consistent labels, required indicators, helper/error placement, grouping, and save/cancel hierarchy; do not change field behavior.
- **Dashboard:** reorganize the existing role-aware content to foreground welcome/context, quick actions, pending work, and exceptions; follow with key indicators, inventory movement, recent activity, and analytics. Do not invent metrics or expose cross-office data to roles that cannot currently see it.

## Dashboard Sketch

```text
┌ Welcome / role and date ─────────────────────── Quick actions ┐
├ Key role-aware operational metrics (responsive cards) ────────┤
├ Pending work / actionable queue ─────── Important exceptions ─┤
├ Inventory movement / trends ─────────── Recent activity ──────┤
└ Detailed analytics and report links ──────────────────────────┘
```

The actual dashboard content remains role-aware. For example, a Requesting Officer sees their existing office-scoped information, not administrative all-office summaries.

## Motion and Accessibility

- Use short transitions for hover/focus/expanded states and one-time, subtle entrance reveals for dashboard sections or cards where they improve orientation.
- Keep controls usable immediately; motion never blocks input or navigation.
- Avoid animating count values by default so operational numbers remain immediately readable and are not mistaken for live updates.
- Respect `prefers-reduced-motion` globally; reduced-motion users receive immediate final states.
- Preserve visible keyboard focus, semantic heading order, accessible names, sufficient contrast, and touch-sized primary controls.
- Avoid animation-induced layout shifts. Charts and status colors must retain readable text/labels and existing underlying values.

## Rollout and Review

1. Define shared tokens and document reusable components in the existing CSS architecture.
2. Apply the system to the dashboard first as the design exemplar; review at desktop, tablet, and phone widths and with reduced motion enabled.
3. Apply shared patterns in module batches, beginning with common list/profile/form patterns, then operational workflows and settings, then report landing screens. Each batch preserves route behavior, role access, form state, and print output.
4. Visually inspect key role-specific routes and print previews after each relevant batch. Fix regressions before moving on.
5. Maintain a route/module inventory and record exceptions where a module requires a task-specific presentation.

## Acceptance Criteria for a Later Implementation Plan

- Shared shell and common components look consistent across modules without removing module-specific information or actions.
- The dashboard retains all existing role gating and data meanings, with pending work and exceptions easier to scan.
- Forms, tables, and navigation work at desktop, tablet, and phone widths without introducing new horizontal overflow on primary routes.
- Keyboard focus and reduced-motion behavior remain clear and usable.
- Existing print/PDF forms retain their approved dimensions and layout.
- No workflow, database, authorization, or audit behavior changes are included without a separate explicit requirement.

## Open Review Point

This is a visual direction proposal, not implementation approval. Confirm the direction and whether the proposed dashboard ordering should foreground pending work before KPI cards; after approval, create an implementation plan and reviewable dashboard prototype before the module rollout.
