---
description: Accessibility standard — WCAG 2.1 AA (the basis of RGAA and EAA), what axe covers, what stays manual, and the definition of done for a screen.
paths:
  - "**/*.twig"
  - "**/assets/**/*.js"
  - "**/assets/styles/**"
  - "**/src/Twig/Components/**/*.php"
  - "**/src/Form/**/*.php"
  - "**/tests/e2e/**"
---

# Accessibility

**Target: WCAG 2.1 level AA**, the basis of RGAA and of the EAA. It is an acceptance criterion: a
screen that fails it is not done. This file is the single reference — other rules link here.

## Building

- **Semantic HTML first.** `<button>` for actions, `<a href>` for navigation, never a `<div>` with a
  click handler. ARIA only when no native element fits.
- **Structure.** One `<main>` and one `<h1>` per page, no skipped heading level, a unique `<title>`,
  a name on each `<nav>` when there are several.
- **Keyboard.** Everything works with Tab, Enter, Space and Escape (arrows for grids and tabs), in a
  logical order, with no positive `tabindex`. The mini-apps are the highest-risk surface.
- **Focus.** A visible `focus-visible` style in both themes; never `outline: none` without a
  replacement. Content replaced by JavaScript must not drop the focus back to `<body>`.
- **State.** `aria-expanded`, `aria-controls`, `aria-current`, `aria-selected` follow the real state.
  What changes without a page load is announced through a `role="status"` region.
- **Forms.** A `<label>` per field — a placeholder is not one. Errors are tied to their field with
  `aria-describedby`, and what was typed survives the re-render.
- **Images and icons.** A descriptive `alt`, or `alt=""` when decorative. Icon-only controls carry an
  accessible name; decorative SVGs carry `aria-hidden="true"`.
- **Contrast.** 4.5:1 for text, 3:1 for large text, UI and focus indicators, **measured in both
  themes** — see [frontend-styling.md](frontend-styling.md).
- **Colour alone never carries meaning.** Motus marks letter states with relief as well.
- **Motion.** A global rule in `assets/styles/app.css` neutralises animations, transitions and smooth
  scrolling under `prefers-reduced-motion`. Movement driven by JavaScript needs its own fallback.
- **Reflow.** No horizontal scrolling and no lost content at 320 px wide or at 200 % zoom.
- **New windows.** A `target="_blank"` link says so in its accessible name.
- **Kit components keep their accessibility.** Modals go through `Dialog` — see
  [components-shadcn.md](components-shadcn.md).

## Checking

| Level | Covers | Where |
|---|---|---|
| axe, both themes | Contrast, names, roles, labels of a page **at rest** | `tests/e2e/accessibility.spec.js`, CI job `e2e` |
| PHPUnit | Project invariants: landmarks, headings, live regions, labels | `tests/Smoke/AccessibilityTest.php` |
| Manual | Keyboard path, focus order, reduced motion, reflow, announcements, opened or in-progress states | agent `a11y-auditor` |

**A green axe run is not conformance**: it sees neither the keyboard path nor a state it did not open.

## Definition of done for a screen

1. Every new public page is listed in `PAGES` (`accessibility.spec.js`) and in `providePublicPages()`
   (`AccessibilityTest.php`).
2. `make e2e` passes.
3. The manual checks above are done for the screens touched, or reported as not done.
4. A corrected defect leaves a test behind whenever a test can see it.

## See also
- Templates: [frontend-twig.md](frontend-twig.md) · Components: [components-shadcn.md](components-shadcn.md)
- Testing: [testing.md](testing.md)
