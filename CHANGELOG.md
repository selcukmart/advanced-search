# Changelog

All notable changes to this project are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses
[Semantic Versioning](https://semver.org/). Until 1.0, a minor version may
contain breaking changes; they are listed under **Changed**.

## [0.21.0] - 2026-11-30

First public release. Versions up to 0.20.1 were developed privately alongside
the applications that use the bundle; their history is summarised below.

### Added

- `tailwind` theme: the full panel (field chooser, saved searches, statistics,
  sorting, dependent lists) in Tailwind CSS utilities, with dark mode and no
  Bootstrap, Metronic or jQuery. See ADR 0004.
- `data-mcas-collapse-toggle` hook in the script, used by the Tailwind theme to
  fold its panel.
- Label keys `copied`, `prompt`, `more`, `close`, `chip_clear`, `clear_all`,
  `range_from` and `range_to`. Every string a bundled theme prints can now be
  set in configuration.

### Changed

- **Label defaults are English.** Applications that relied on the previous
  Turkish defaults set them under `martcode_advanced_search.labels`.
- The light theme's "clear all" link reads `labels.clear_all` instead of
  `labels.reset`.
- Date placeholders are derived from the field's `input_format`
  (`d.m.Y` becomes `dd.mm.yyyy`).

## Private releases (summary)

- **0.20.0 - 0.20.1** - Light theme redesign: applied filters as removable
  chips, a labelled "More filters" panel, one-box date ranges, the host's date
  picker by configuration. Symfony 8 allowed.
- **0.19.0** - A schema may declare its own tenant scope (ADR 0003).
- **0.18.0** - Light theme and per-page theme choice (ADR 0002).
- **0.17.x** - Tenant isolation fails closed when the provider returns null.
- **0.15.0 - 0.17.0** - Dependent (cascading) lists, narrowed by one or more
  parents and empty until a parent is chosen; the panel folds on its own.
- **0.10.0 - 0.14.x** - Grouping ("how many of each"), saved searches with an
  install command, saved-search tokens and menus, save and copy behind a write
  guard that fails closed, CSRF through Symfony's component.
- **0.7.0 - 0.9.x** - Per-field `extra` options for custom predicates, a
  configurable prefix so nothing is borrowed from the host, the bundle's own
  script and stylesheet.
- **0.1.0 - 0.6.x** - Bundle skeleton and configuration, schema, types and join
  graph, criteria and validation, query building with join pruning and fan-out
  protection, Twig themes with block inheritance, HTTP layer with state and
  POST-redirect-GET (ADR 0001).

[0.21.0]: https://github.com/selcukmart/advanced-search/releases/tag/v0.21.0
