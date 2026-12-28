# UASPMS Android Icon and Camera Snap Design

## Intent

Give the UASPMS Android app a distinctive launcher icon that includes the existing University of Antique seal, and make the floating scan/camera button settle neatly against an edge after a drag.

## Goals and non-goals

- Reuse the official UA seal asset without redrawing or altering the seal.
- Add a clear UASPMS-specific inventory/asset visual using the current navy/teal palette.
- Keep adaptive, round, and monochrome launcher icon variants consistent.
- Snap the floating scan button to the nearest of the four usable content edges after drag, with a short animation and bounded positioning.
- Do not change scan behavior, app navigation, server behavior, or notification behavior.

## Approaches

1. **UA seal in a navy/teal asset mark (recommended):** keep the seal recognizable and pair it with a simple inventory motif. This balances university identity, small-size legibility, and UASPMS specificity.
2. **UA seal only:** most official and simplest, but it would look like a general university app and retain too much fine detail at launcher size.
3. **Redrawn/stylized UA crest:** potentially bold, but risks changing the official mark and adds unnecessary design work.

The app already uses adaptive vector launcher resources and has a movable scan FAB. No new library is needed. The FAB currently follows the finger and clamps within its parent; release handling can add nearest-edge snapping without changing taps or scanning.

## Proposed design

- Use the existing `spams/assets/img/ua-logo.png` as the source for the official UA seal, packaged as an Android launcher resource.
- Compose it within a high-contrast navy/teal adaptive icon with a minimal asset/inventory cue. Keep the seal intact and centered; preserve legibility at small sizes and provide a monochrome silhouette for themed icons.
- On drag release, compare distances to the parent’s left, right, top, and bottom bounds, then animate the FAB to the nearest edge while keeping the other axis clamped. A tap continues to launch the scanner.

## Open approval

This is a proposed design. Implementation should begin after the user approves it or requests a change.
