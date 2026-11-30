# 0003. Tenant scope declared by the schema

> **Status:** Accepted (0.19.0)
> **Date:** 2026-10-16

## Context

Tenant isolation is one global rule (`DbalQueryAdapter::applyTenant()`). With
`tenant.enabled`, the base table gets `base.<column> = :tenant` and, with
`propagate_to_joins`, every join gets the same predicate. No tenant throws
`TenantNotResolvedException`: the query never runs without the predicate
(fail closed). With isolation off, nothing is added.

Some lists do not fit that rule:

- A list of the tenant table itself. `companies` has no `company_id`; a reseller
  sees its customers by `dealer_id`; the root company sees every company. Its
  joins (the parent company and the reseller's name) go to `companies` again.
- Workarounds already existed: a schema wrote custom predicates for a template
  table, because joining it would add the tenant predicate to a table that has
  no tenant column.

## Decision

1. **A schema may declare its scope; without a declaration nothing changes.**
   The default stays the configured column with propagation. Existing schemas,
   and applications with isolation off, are unaffected.
2. **Two scopes besides the default:**
   - `TenantScope::column('dealer_id')`: `base.dealer_id = :tenant` instead of
     the configured column (a reseller's customer list).
   - `TenantScope::exclusiveTo(1)`: the schema runs only for that tenant and
     adds no row predicate (the root company's full list). Any other tenant is
     refused.
3. **Joins under a declared scope follow the base row:**
   `join.<tenant column> = base.<identifier>`, for `companies` as the base
   `k.company_id = c.id`. The predicate goes into the join's ON clause, not
   WHERE, so a LEFT join keeps base rows that have no match (the configured
   rule, unchanged, still puts it in WHERE). A join whose ON clause already
   binds it to the base row by key, such as the self-join `p.id = c.parent_id`,
   says so with `JoinScope::boundByOn()`. Nothing is silent: an undeclared join
   under a declared scope gets the follow-base predicate, and a table without
   that column fails the query instead of widening it.
4. **Fail closed in every scope.** No tenant refuses the query
   (`TenantNotResolvedException`); `exclusiveTo()` with another tenant refuses
   it (`TenantScopeDeniedException`). A declared scope applies even with global
   isolation off: a schema that declares a scope never runs without it.
5. **Session and saved-search state** keep their tenant key; nothing changes
   there.

## Consequences

- New value objects `TenantScope` and `JoinScope`; `SearchSchemaBuilder::scope()`
  and `join(..., scope:)`; `SearchSchema` and `JoinDefinition` carry them;
  `DbalQueryAdapter::applyJoins()` (the ON clauses) and `applyTenant()` read
  them. List and count queries share both methods, so both get the same scope.
- Tests in `tests/Query/DbalQueryAdapterTest.php`: the default unchanged (column
  and propagation), `column()`, `exclusiveTo()` (matching tenant, another tenant,
  no tenant), follow-base joins, `boundByOn()` joins, a declared scope with
  isolation off.
- A minor version: the change is additive and existing schemas behave as
  before.
