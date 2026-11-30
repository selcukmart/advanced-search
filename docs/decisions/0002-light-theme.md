# 0002. The light theme and choosing a theme per page

> **Status:** Accepted (0.18.0)
> **Date:** 2026-10-03

## Context

The default theme is a full search panel: a portlet, four columns of fields, a
field chooser, saved searches. That is the right shape for dense admin screens.
The top of a list page needs only a search bar: a few boxes and a button. The
goal was one source of truth: rather than writing a second search for list
pages, give this bundle a second look.

Until now the theme was chosen only in configuration, one per application. An
application that has both full panels and search bars needs the choice to move
down to the page.

## Decision

- **Choice per page:** `search_start(search, {theme: 'light'})`. The short names
  are `default` and `light`; any other value must be a template name (`@...` or
  a path). An unknown short name throws: a typo must not quietly render the
  default theme. Without the option, behaviour is exactly as before.
- **How the choice travels:** view objects are immutable and a field view does
  not know its search. The theme is recorded for that search at `search_start`;
  `search_widget` and `search_end` use it; `search_field` renders with the
  theme of the innermost open search. `search_end` closes the record.
- **Fallback chain:** the chosen theme, then the configured theme, then the
  bundle default.
- **The light theme** takes the default theme with `use` and redefines the bar,
  "More filters", the text, choice and label blocks. Which fields sit in the bar
  is the view's decision (the first `initially_visible`, plus any field with a
  value or a rejection); the theme only draws. The script hooks (`data-mcas-*`)
  are the same, so dependent lists keep working. No portlet, no field chooser,
  no saved searches, no grouping.
- **Style:** two layout rules under `[data-mcas-light]`; colour and type come
  from the host application's skin.

## Consequences

- Existing consumers get the same output without changing anything.
- A consumer that wants the light theme with its own look writes its own
  template, `use`s the light theme and passes `{theme: '@App/...'}`.
