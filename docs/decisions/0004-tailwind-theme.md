# 0004. A Tailwind theme

> **Status:** Accepted (0.21.0)
> **Date:** 2026-11-30

## Context

The default theme is Bootstrap 3 markup with Metronic-style portlet classes,
and the light theme borrows its colour and type from the host skin. Both assume
an admin skin of that family. Many Symfony applications today are built with
Tailwind CSS instead, and for them the bundle rendered unstyled markup and a
panel that could not fold, because folding was the portlet widget's job.

## Decision

- **A third bundled theme, `tailwind`,** with the full feature set of the
  default theme: field chooser, saved searches and statistics, sorting links,
  dependent lists, rejected-input notice. Short name `tailwind`, constant
  `SearchRuntime::TAILWIND_THEME`.
- **No host widget.** The panel folds with a button carrying
  `data-mcas-collapse-toggle`; the bundle script toggles the body's `hidden`
  attribute and `aria-expanded`. The field chooser and the saved-search menus
  are native `<details>` elements, which need no script and work with a
  keyboard. Opening the field chooser while the panel is folded unfolds it, as
  in the default theme.
- **Classes written out in full.** Tailwind generates only the classes it finds
  in scanned files, so nothing is assembled from fragments; the grid column
  count maps to literal `lg:grid-cols-1` ... `lg:grid-cols-6`. A test locks
  this. The host adds the bundle's `Resources/views` to its Tailwind sources.
- **`hidden` keeps working.** Preflight hides `[hidden]`, but a display utility
  on the same element would win. No element the script can hide carries a
  display utility of its own.
- **Dark mode** through `dark:` variants and `color-scheme: dark`, so native
  controls (checkboxes, select menus) follow.
- **The same naming rules.** Classes and ids carry the configurable prefix;
  script hooks are the fixed `data-mcas-*` attributes; no inline styles. Built
  on the default theme with `use`, so a block it does not redefine is the
  default's.

At the same time the label defaults moved to English, and every string a
bundled theme prints became a configuration key, so translating the panel
never requires overriding a block.

## Consequences

- Applications on Tailwind 3 or 4 get a finished panel with one line of
  configuration and one `@source` (or `content`) entry.
- The script gained a fold handler that is inert unless a theme renders
  `data-mcas-collapse-toggle`; the default and light themes are unaffected.
- Consumers that relied on the Turkish label defaults set them in
  configuration (see the README).
