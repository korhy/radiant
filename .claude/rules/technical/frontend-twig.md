---
description: Frontend conventions — Twig templates, shadcn kit components, underscore partials as the exception, Webpack Encore.
paths:
  - "**/*.twig"
  - "**/assets/**"
  - "**/*.css"
  - "**/*.js"
  - "**/webpack.config.js"
---

# Frontend Twig

## Principles
- Twig stays **declarative**: minimal logic, no heavy processing, no Doctrine queries.
- **Réutiliser avant d'écrire.** Avant d'ajouter du balisage, chercher un composant du kit, puis un
  partiel existant dans `templates/components/**`. Extraire dès que le balisage se répète.
- **No inline `<script>`**: JS goes through Webpack Encore + Stimulus (see
  [ux-stimulus-turbo.md](ux-stimulus-turbo.md)).
- Load assets with the Encore helpers — `{{ encore_entry_link_tags('app') }}` /
  `{{ encore_entry_script_tags('app') }}` (already wired in `base.html.twig`). New entrypoints are
  declared in `webpack.config.js` via `addEntry`. There is a single `app` entry today; adding another
  is a decision, not a reflex.
- Styling is **Tailwind utility-first** — see [frontend-styling.md](frontend-styling.md).

## Composants

**Un composant visuel part du kit shadcn**, rendu avec la syntaxe namespacée :

```twig
<twig:Dialog id="app-detail">
    <twig:block name="content">…</twig:block>
</twig:Dialog>
```

Les Twig Components sont configurés pour cela : `config/packages/twig_component.yaml` déclare
`anonymous_template_directory` **et** le mappage `App\Twig\Components\`. Voir
[components-shadcn.md](components-shadcn.md).

**Quand le kit ne couvre pas le besoin, écrire un composant du projet aux mêmes conventions** —
`SectionHeader`, `InfoDisclosure` — plutôt qu'un partiel. Il ne porte que des classes structurelles ;
l'appelant l'habille. Voir [components-shadcn.md](components-shadcn.md).

**Les partiels préfixés d'un tiret bas restent l'exception**, pour ce qui ne prend aucune
variation :

```twig
{{ include('components/_app_detail_drawer.html.twig', { app_detail: app_detail }) }}
```

- Ils vivent dans `templates/components/`, **préfixés d'un `_`**, en `snake_case`.
- Ils reçoivent leurs variables **explicitement**, par le second argument d'`include()`. Ne pas
  compter sur le contexte ambiant.
- Un partiel, une responsabilité.
- **La famille `_icon_<slug>.html.twig` est contractuelle**, pas décorative : le Stream Deck résout
  le nom de fichier depuis le slug de l'`App` au rendu. Voir
  [../business/radiant.md](../business/radiant.md).

Quand un composant a besoin de **données**, ne pas interroger la base dans le gabarit : le contrôleur
les passe. Repositories uniquement, jamais de Doctrine dans Twig. Seule exception, les composants du
layout de base : voir [components-shadcn.md](components-shadcn.md).

## Accessibility (mandatory)

Every template is held to [accessibility.md](accessibility.md): how to build, what to check, and when
a screen is done.

## Style gate

`templates/**` is checked by **twig-cs-fixer** (`make twig-cs-fixer`, autofix with
`make twig-cs-fixer-fix`), and the same check runs in CI. Let the autofixer handle quoting,
whitespace and indentation instead of hand-editing them. JS and CSS still have **no** gate — see
[linting.md](linting.md).

## See also
- Accessibility: [accessibility.md](accessibility.md)
- Tailwind utility-first styling: [frontend-styling.md](frontend-styling.md)
- Interactivity layer: [ux-stimulus-turbo.md](ux-stimulus-turbo.md)
- Backend conventions feeding the templates: [backend-php.md](backend-php.md)
- Output escaping / sanitized `|raw`: [security.md](security.md)
