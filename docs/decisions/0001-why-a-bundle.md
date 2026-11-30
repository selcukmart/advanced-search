# 0001. Rebuilding advanced search as a standalone Symfony bundle

> **Status:** Accepted
> **Date:** 2026-09-02

## Decision

Advanced search is rebuilt as an independent Symfony bundle, without reusing
the legacy search engine. The bundle is meant to be published as open source,
so it knows no class of any application that uses it.

## Context

The legacy engine sat behind close to 90 admin listings in one application and
168 in another. It had been in production for twelve years and carried the
listing performance of both. It could not move to Symfony.

### Why the legacy engine cannot run under Symfony

Four hard blockers were measured, none of them solvable by configuration:

| Blocker | Consequence |
|---|---|
| Table mapping read from `$GLOBALS` | Controllers have no such globals; the mapping comes back empty and numeric-field detection breaks |
| `$_POST` read directly | The Request object is bypassed, a pattern that had already caused four bugs |
| State kept in `$_SESSION` | Symfony's session abstraction is skipped and nothing can be tested |
| A callable chosen by the client | A base64 segment in an input *name* was decoded and called; one branch did not even check `is_callable` |

Values were "protected" with `addslashes()`. Column and table names were not
protected at all.

### Why a per-screen solution is not enough either

A hand-written criteria object works for one screen. Hundreds of screens cannot
be written one by one, and the whole system is moving to Symfony, so the core
has to be **independent and reusable**.

## Prior art

The approach has a name and lives in three literatures:

- **Semantic layer:** a field carries its own SELECT, JOIN and GROUP BY
  contribution. Looker (explores and joins), Cube (cubes and views), Omni
  (topics).
- **Join pruning:** only the joins a query needs are added. Omni behaves this
  way with `always_join_all_topics: false`; Cube resolves the join path and
  pushes members down.
- **Query Object / FilterSet:** the criteria side. Fowler's Query Object,
  Doctrine Criteria, django-filter, Ransack.

**The difference here:** Looker, Cube and Omni prune by the **select axis**
(which columns the user asked to see). This bundle prunes by the **filter
axis** (which field the user searched in) and adds that field's select at the
same time. No BI tool was found that prunes on the filter axis, because a BI
tool has no fixed result grid. An admin CRUD listing has a fixed column set and
sixty-odd filters, and there the filter axis is the right one.

### Three lessons taken from them

1. **A join graph with cardinality.** Looker and Cube declare a join once, with
   its relationship type. The legacy engine repeated the full join chain as a
   string in every field and de-duplicated by exact string equality after
   normalising whitespace. One stray space meant a duplicate join and a silent
   fan-out.
2. **Fan-out protection.** Looker's symmetric aggregates are on by default, so
   aggregates stay correct across a fan-out. In the legacy engine a
   `GROUP BY base.id` rescued the listing, but a `SUM` beyond a one-to-many
   join in the statistics silently inflated.
3. **A predicate vocabulary.** Ransack ships some twenty matchers (`_cont`,
   `_gteq`, `_lteq`, `_null`). The legacy engine had four: equality,
   Turkish-aware LIKE, IN and BETWEEN, and twelve years of screens never wanted
   more.

## Decisions

### D1. Symfony component design, not DDD

DDD's tools model business complexity. There is no business domain here, only a
technical mechanism, and a team adopting the bundle would not share anyone's
ubiquitous language.

The reference is the **Symfony Form component**: types as tagged services, a
builder chain, an `OptionsResolver` per type, `buildView()` producing a DTO
that Twig theme blocks render. API Platform filters are the second reference.

Taken from DDD: immutability, value objects, strict layering. Left out:
aggregates, repository-as-collection, application services.

### D2. The bundle knows no application

Allowed dependencies: `symfony/config`, `dependency-injection`,
`http-foundation`, `http-kernel`, `event-dispatcher`, `options-resolver`,
`security-csrf`, `doctrine/dbal`, `twig`.

Forbidden: any application class, any template engine other than Twig,
`$_SESSION`, `$_GET`, `$_POST`, `$GLOBALS`.

Tenant information arrives through `TenantProviderInterface`. The bundle ships
`NullTenantProvider`; an application writes its own provider. The bundle never
sees the application's tenant class.

### D3. A builder chain first, arrays second

A schema is declared with `SearchSchemaBuilder`, because `OptionsResolver`
**throws** on an unknown key. The legacy engine had field types that were
declared for years but never implemented; the renderer failed `is_callable`,
silently `continue`d, and those fields never appeared on screen without anyone
noticing.

An array factory (`SearchSchemaFactory::fromArray()`) still exists, not for
migration but for **dynamic schemas**: fields generated from database metadata
produce an array, and the factory turns it into builder calls.

### D4. Input names are opaque; meaning lives in the schema

```
s[name]   s[created][from]   s[created][to]   g[]=status   sort=name   dir=desc
```

In the legacy engine the input name *was* the protocol: encoded field ids,
suffixes for numeric ranges, numbered range markers, base64 segments. All of
the fragility came from there. With short, opaque names there is no name
parsing problem left.

### D5. Criteria are stored, never SQL

The legacy saved searches stored the engine's session buckets, including
**raw SQL fragments**. The new store keeps a JSON criteria document.

Saved searches become portable, reviewable and versionable, and the problem of
recovering criteria from generated SQL never arises. The URL shape is kept:
`/orders?search_query=2dcc5539fe71ed47176c655815e055e1`.

### D6. Deep links become a first-class declaration

Deep links such as `?status=1` are legitimate and must keep working. The new
form is an explicit declaration in the schema: `->bindQueryParam('status')`.
Only declared parameters are read; every other query key is ignored, and no
column name can come from input.

This closes a hole: the legacy engine translated `__` in any query key into
`.` and fed key and value into the WHERE clause without validation.

### D7. Sorting is part of the schema

It cannot be left outside: if the sorted column's join is not pulled in, the
query fails. `JoinResolver` resolves the filter, grouping and sorting axes
together.

The sort link carries the current query string, including the saved-search
token; otherwise sorting would drop the search.

**The first direction depends on the field type.** The legacy engine sorted
everything ascending on the first click, which is right for text but wrong for
dates and numbers:

| Field type | First click |
|---|---|
| text, choice | `asc` |
| date, number | `desc` |

A field overrides it with `first_direction`.

### D8. Grouping is a mode of the same pipeline, not a second system

The legacy engine ran grouping in parallel: its own session bucket, its own
`GROUP BY` injection, its own label map, and a step that rewrote the whole
query.

Here a field carries `groupable: true` and a `groupLabel`, and **the same
`JoinResolver`** runs. Three modes, one pipeline:

| Mode | Output |
|---|---|
| `LIST` | rows |
| `COUNT` | the row count, over the same joins and conditions |
| `AGGREGATE` | a dimension and its measures (statistics, charts) |

### D9. Fan-out never produces a silently wrong number

A join declaration carries its cardinality (`MANY_TO_ONE` / `ONE_TO_MANY`).
When a `ONE_TO_MANY` join is resolved, list mode requires `GROUP BY base.id`,
and aggregate mode either counts `DISTINCT base.id` or throws, as configured.
Looker's symmetric aggregates are not reimplemented; a guard rail is put in
their place.

### D10. No schema cache in the first version

Choice lists change per tenant. Caching before measuring is premature
optimisation that gets in the way.

## Behaviours that must survive

Things a naive rewrite would silently drop. Each was written on purpose in the
legacy engine:

| # | Behaviour |
|---|---|
| 1 | Turkish-aware LIKE: accent and case variants, so `seyma` finds `Şeyma` and `İSTANBUL` folds correctly |
| 2 | Pairing the two halves of a range even when only one half is submitted |
| 3 | Telling a numeric range from a date range: a calendar or two narrow boxes, convert to a timestamp or not |
| 4 | Phone number normalisation across the many ways a number was typed |
| 5 | Formatting a value for display through a callback |
| 6 | Searching the same date column by day, month or year |
| 7 | A field that joins and selects but never filters (`dont_use_in_sql`) |
| 8 | Sticky forms: after a search the boxes show what was searched |
| 9 | Field visibility: the first N fields open, a searched field always open |
| 10 | The sort link built into the field label |
| 11 | A reset key, and POST-redirect-GET |
| 12 | The panel opens by itself when a search is in effect |
| 13 | The tenant predicate on every join |

Item 13 moves into configuration: `tenant.propagate_to_joins: true` turns a
habit written by hand into a guarantee.

## Security holes closed

| Hole | Legacy | Bundle |
|---|---|---|
| Client-chosen callable | A base64 segment of an input name was called | Custom predicates are tagged services referenced by id in the schema; nothing is resolved from input |
| Unescaped dotted keys | Key and value went straight into the SQL string | Column references come from the schema only |
| `addslashes` as value protection | Hand-escaped values | Every value is a bound parameter |
| SQL used as a regex | Join de-duplication ran a regex over SQL fragments | The Query Builder API |

## Alternatives rejected

**Wiring the legacy chain into Symfony through configuration.** The four hard
blockers cannot be configured away, and connecting new code to a client-chosen
callable chain is not acceptable.

**Legacy rendering with DBAL filtering.** The legacy templates printed the
saved-search and statistics buttons unconditionally; this path would have left
dead buttons on every screen.

**Spreading the per-screen criteria pattern.** Hundreds of screens cannot be
written one by one.

**DDD layering.** There is no business domain, and it would be a barrier for
any team adopting the bundle.

## Where it was proven

The first consumer was chosen because it pushes the design: a duplicate
registration work list with a two-sided pair table, joins to people and
identity records, and an organisation hierarchy behind them. Join pruning was
exercised from day one. A small screen with no joins, no ranges and no grouping
would have shaped a core that breaks on the next screen.

Schemas, the theme and the tenant provider live in the consuming application;
the bundle still knows none of them.
