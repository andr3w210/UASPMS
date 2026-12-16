# SPAMS Vessa-Inspired UI Revision — Design for Review

**Status:** Approved for implementation on 2026-12-16. The user reviewed the dashboard direction and authorized carrying it through the remaining module families.

## Intent

Make the visual change in the system-wide rollout unmistakable while adapting the Vessa reference to SPAMS and the University of Antique. The user should experience a cohesive, modern operations workspace—not a commerce dashboard clone.

## What the reference contributes

- A calm warm-neutral canvas with floating, rounded surfaces.
- A compact but clear navigation frame and a spacious, confident welcome area.
- Distinct dashboard groups for at-a-glance indicators, trends, activity, and actionable work.
- Brief entrance and hover feedback that adds polish without interrupting work.

## Goals

- Preserve the UA logo, navy/gold identity, existing labels, role-scoped metrics, URLs, and workflows.
- Make the dashboard a noticeably redesigned visual exemplar, then propagate its tokens and reusable patterns through all SPAMS modules.
- Improve scanability with a warm canvas, layered white surfaces, clearer section rhythm, confident headings, and consistent card/table/form treatments.
- Add short, one-time entrance transitions and intentional hover/focus feedback; support reduced-motion preferences.
- Keep operational data immediately readable and functional.

## Non-goals / safeguards

- Do not copy Vessa branding, assets, commerce concepts, or exact screen content.
- Do not modify business logic, SQL, permissions, role guards, request schemas, CSRF, audit behavior, values, or navigation destinations.
- Do not change PAR/ICS/IIRUP/WMR or other official print/PDF output.
- Do not use continuous loops, count-up animation, animated charts, scroll-jacking, parallax, or motion that delays a control.
- Do not invent dashboard data for the mockup or replace real work queues with decorative cards.

## Approaches considered

1. **Keep the current restrained pass.** Lowest regression risk, but it does not meet the expected Vessa-level visual difference.
2. **Vessa-inspired institutional redesign (recommended).** Retain the UA identity and task-oriented structure while revising the shell, dashboard composition, surface language, and motion; roll out through shared patterns and module batches. This best balances the user's visual goal with reliability across operational screens.
3. **Clone the reference closely.** Strongest resemblance, but would weaken UA identity and may not suit dense government workflows; not recommended.

## Proposed dashboard direction

- **Shell:** preserve the current navigation information architecture and labels; style it as a stable, labeled navy sidebar with a gold active marker. Use a light floating top bar for page context, search, notifications, and account actions.
- **Canvas and surfaces:** use a warm, low-contrast stone background, crisp white cards, softer borders, generous rounded corners, and restrained shadows. Use UA navy for hierarchy and gold sparingly for emphasis.
- **Welcome block:** role-appropriate greeting/context and date, with existing quick actions aligned as a clear primary/secondary pair. No new data or actions.
- **Metrics:** four existing role-aware indicators in a responsive row, larger value typography, small category icon, and concise labels. Values remain static and immediately visible.
- **Operations first:** a prominent pending-work queue and exceptions panel appear before analytics. Follow with existing inventory movement/trends and recent activity, preserving current office scope and empty states.
- **Responsive behavior:** keep actionable content first on mobile; stack cards; retain labeled navigation through the existing responsive menu rather than hiding labels behind an icon-only rail.

## Motion

- One-time fade-and-rise for dashboard sections/cards, staggered by a small fixed interval; no transform or opacity state may delay controls.
- Short hover/focus elevation and color transitions on interactive cards and buttons.
- No repeated animation after initial entry, no number roll-up, and no animation for changing live values.
- Under `prefers-reduced-motion: reduce`, content is shown immediately and all nonessential transitions are disabled.

## Rollout and approval gate

1. User reviews a static, non-production HTML/CSS dashboard concept at desktop and narrow widths. It has no live data or functional actions; placeholder numbers use em dashes. **Complete.**
2. Implement the dashboard visual exemplar and shared-shell design tokens, preserving role guards and source data. **Complete and pushed as `7a577b9`.**
3. Apply shared patterns module-family by module-family, preserving task-specific layouts and making narrow presentation-only fixes where needed. **In progress.**
4. Keep print, responsive, reduced-motion, keyboard focus, and role-scope checks in each rollout checkpoint.

## Acceptance criteria

- The dashboard is visibly more expressive than the current implementation while clearly retaining UA identity.
- No values, routes, action availability, role scope, workflows, or official print output change.
- Motion is brief, purposeful, input-nonblocking, and absent when reduced motion is requested.
- The same shared visual language carries across module families without reducing the usability of dense forms and tables.
- The user approves the dashboard exemplar before product UI changes begin.
