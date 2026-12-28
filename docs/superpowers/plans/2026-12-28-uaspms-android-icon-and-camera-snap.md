# UASPMS Android Icon and Camera Snap Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add an adaptive UASPMS launcher icon featuring the official UA seal and make the floating scan button snap to its nearest usable edge after a drag.

**Architecture:** Reuse the existing Android adaptive-icon resources, adding a packaged copy of the existing UA seal and a compact inventory motif. Extend the existing scan FAB touch handler to animate to the nearest parent edge on release; leave tap and scan actions unchanged.

**Tech Stack:** Android resources (XML/vector/bitmap), Kotlin, AndroidX Material FAB.

**Spec:** [2026-12-28-uaspms-android-icon-and-camera-snap-design.md](../specs/2026-12-28-uaspms-android-icon-and-camera-snap-design.md)

## Global Constraints

- Keep the official UA seal intact; do not redraw it.
- Keep adaptive, round, and monochrome icon variants consistent and legible at launcher size.
- Do not add dependencies or change scan, navigation, server, or notification behavior.
- Keep the scan FAB within its parent and preserve tap-to-scan behavior.

## Review Focus

- Adaptive icon masks and themed icons: the UA seal remains centered and the monochrome variant remains visible.
- Drag release near each edge/corner: the FAB settles on the nearest usable edge without leaving parent bounds.
- Tap without dragging or gesture cancellation: scanner behavior is unchanged and the button does not unexpectedly jump.

---

### Task 1: Build the UASPMS adaptive launcher icon

**Files:**
- Create: `android/app/src/main/res/drawable-nodpi/ua_logo.png` (copy of `spams/assets/img/ua-logo.png`)
- Modify: `android/app/src/main/res/drawable/ic_launcher_foreground.xml`
- Modify: `android/app/src/main/res/drawable/ic_launcher_background.xml`
- Modify: `android/app/src/main/res/drawable/ic_launcher_monochrome.xml`

**Interfaces:**
- Consumes: existing UA seal asset and launcher colors.
- Produces: adaptive launcher layers that show the intact UA seal with a simple asset/inventory cue; themed launchers receive a single-color silhouette.

- [x] Package a circular transparent copy of the existing UA seal, preserving all pixels inside the seal.
- [x] Compose the foreground/background as a high-contrast navy/teal UASPMS mark with the intact seal centered inside a thin gold ring.
- [x] Simplify the monochrome resource to an asset-mark silhouette and verify the adaptive icon XML references all expected layers.
- [x] Compile Android resources with AAPT2 and run `git diff --check`.
- [ ] Complete the Android Gradle/Kotlin compile; Gradle initialization stalled before emitting task output.

### Task 2: Snap the floating scan button to its nearest edge

**Files:**
- Modify: `android/app/src/main/java/com/uaspms/mobile/MainActivity.kt` in `configureMovableScanFab()`

**Interfaces:**
- Consumes: current touch deltas, parent width/height, and the FAB measured width/height.
- Produces: after a completed drag, a short animation to the nearest of the left/right/top/bottom usable parent edges; tap and cancellation behavior remain unchanged.

- [x] On `ACTION_UP` after a drag, compute the current clamped bounds and the FAB distances to all four edges.
- [x] Animate only the nearest axis to its edge; keep the other axis clamped.
- [x] Leave tap handling unchanged and do not snap on `ACTION_CANCEL`.
- [x] Run `git diff --check`.
- [ ] Complete the Android Gradle/Kotlin compile; Gradle initialization stalled before emitting task output.
