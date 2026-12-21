# Global Table Actions Design

## Intent

Make row actions easier to scan across SPAMS modules by showing up to three primary icon actions, with all remaining actions in a consistent three-dot menu. Every icon-only control receives an accessible name and tooltip.

## Scope

- Apply to standard list tables throughout the SPAMS application, including master data and operational modules.
- Preserve each module's existing destination, request method, CSRF fields, role checks, confirmation behavior, and action availability.
- Do not change actions on forms, print layouts, message threads, or non-row toolbars unless they are part of a table row's action cell.

## Approaches considered

1. **Shared table enhancement (recommended):** Detect action columns and normalize their existing links/buttons/forms into up to three visible icon controls plus a three-dot overflow. This keeps current backend actions and policies intact while providing a uniform presentation.
2. **Rewrite each module separately:** Provides maximal local control but creates a large repeated change and risks inconsistent behavior.

The shared approach is preferred because the same presentation is requested across modules and action logic should remain module-owned.

## Interaction and priority

- Show the highest-priority safe actions first: View, Edit, then that module's main workflow action (for example Receive, Print, or Issue), when present.
- Destructive actions and secondary actions remain in the overflow menu.
- If fewer than three safe primary actions exist, show the available actions; do not promote a destructive action just to fill a slot.
- Use Bootstrap Icons already bundled by SPAMS. Keep controls keyboard focusable, with descriptive `aria-label` and `title` text; initialize Bootstrap tooltips consistently.
- Overflow uses the existing Bootstrap dropdown behavior and remains usable in clipped table/card containers.
- At narrow widths, maintain reachable hit areas and avoid widening the table beyond its current responsive behavior.

## Safety and compatibility

- Presentation-only change; no SQL, migrations, action handlers, authorization changes, or transaction behavior changes.
- Preserve action order and route semantics for actions that cannot be confidently classified; place unknown actions in overflow.
- Do not transform elements outside a confirmed action column.
- Validate representative master-data and operational tables, including rows with fewer than three actions and rows with permission-gated actions.

## Acceptance criteria

- Standard SPAMS action columns consistently show up to three primary icon actions and move remaining actions to a three-dot menu.
- Every icon-only action has a tooltip and accessible name.
- Existing link/form behavior, permission visibility, CSRF, and confirmations remain intact.
- The shared change does not alter unrelated table controls or non-table actions.
