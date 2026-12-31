---
name: new-app
description: Scaffold a complete Stream Deck mini-app for Radiant — controller, service, App row, template, mandatory icon partial, Stimulus controller with its manual registration, drawer, and the tests that cover a public page. Use when the user asks to add a mini-app, a new tile on the Stream Deck, a new /app/<something> page, or "/new-app".
---

# /new-app — Scaffold a Stream Deck mini-app

Taquin, Motus and Cookbook share one anatomy. This recipe reproduces it, including the pieces that
fail **silently** when forgotten: the Stimulus registration and the accessibility coverage.

An app hosted elsewhere needs only steps 3 and 5, with `url` instead of `route` — see
[radiant.md](../../rules/business/radiant.md).

A mini-app with real rules or an external service goes through `/feature`, whose plan points here.

## Step 0 — Read first
- [radiant.md](../../rules/business/radiant.md) — the Stream Deck contract and the `App` entity
- [accessibility.md](../../rules/technical/accessibility.md) — what "done" means for a screen
- [frontend-styling.md](../../rules/technical/frontend-styling.md) and
  [components-shadcn.md](../../rules/technical/components-shadcn.md) — tokens and kit components
- The closest existing mini-app: Taquin (client-side), Motus (server logic), Cookbook (external API)

## Step 1 — Inputs

Ask with **AskUserQuestion** for what is missing, then confirm the plan before writing.

| Input | Notes |
|---|---|
| **slug** | lowercase, unique; drives the route, the template folder **and the icon filename** |
| **label**, **description** | French, visitor-facing |
| **position** | default: last |
| **logic** | client-side, server service, or external API |
| **JSON endpoint** | needed or not |
| **drawer content** | `techStack`, `challenges`, `improvements`, `resources` — shapes in `AppCrudController::configureFields()` |

## Step 2 — Backend

One controller per mini-app, `src/Controller/<Name>Controller.php`, modelled on `MotusController`:

```php
#[Route('/app/<slug>', name: '<slug>')]
public function index(AppRepository $appRepository): Response
{
    return $this->render('app/<slug>/index.html.twig', [
        'app_detail' => $appRepository->findBySlug('<slug>'),
    ]);
}
```

- `app_detail` feeds the shared drawer: always pass it.
- Logic goes to `src/Service/<Name>/`, stateless, modelled on `MotusService`.
- A JSON endpoint is a second action returning `JsonResponse`, with every parameter cast and clamped
  — see [security.md](../../rules/technical/security.md). The route is public unless you gate it.

## Step 3 — The `App` row

Default: a **migration** (`make db-migration`, then write the INSERT), so the tile exists in every
environment. It runs unattended in production, in the same release as the icon and the route — see
[deployment.md](../../rules/technical/deployment.md). Through `/admin`, the row exists only where it
was typed: create it after the code is deployed, never before.

`route` holds the route **name**, not the path.

## Step 4 — Template

`templates/app/<slug>/index.html.twig` extends `base.html.twig`, sets a unique `<title>` and one
`<h1>`, and ends with the drawer:

```twig
{{ include('components/_app_detail_drawer.html.twig', { app_detail: app_detail }) }}
```

Start from kit components, style with token utilities (`bg-surface-raised`, `text-brand-fg`), never a
literal colour. A rules or help panel uses `InfoDisclosure`.

## Step 5 — Icon partial

`templates/components/_icon_<slug>.html.twig` — **the homepage throws without it**. Inline SVG with
`aria-hidden="true"`, a `viewBox`, `currentColor`, and no fixed width or height.

## Step 6 — Stimulus controller

1. `assets/controllers/<slug>_controller.js`: `static targets` / `static values`, private fields,
   cleanup in `disconnect()`. URLs come from a Stimulus value, not from a literal.
2. **Register it** in `assets/bootstrap.js` — an unregistered controller never runs, and no error says so:
   ```js
   import <Name>Controller from './controllers/<slug>_controller.js';
   app.register('<slug>', <Name>Controller);
   ```

## Step 7 — Tests

- `publicRouteProvider()` in `tests/Smoke/PublicRoutesTest.php`
- `providePublicPages()` in `tests/Smoke/AccessibilityTest.php`
- `PAGES` in `tests/e2e/accessibility.spec.js`
- A unit test for the service when it carries rules; `MockHttpClient` for an external API

## Step 8 — Verify

```bash
make ci
npm run dev
make e2e
```

Then load `/app/<slug>` **and `/`**, where a missing icon or a wrong route name breaks. Run the
`a11y-auditor` agent on the new page.

## Report
Files created, how the `App` row ships, the icon and the `bootstrap.js` registration, test results,
and the accessibility checks that were not done.
