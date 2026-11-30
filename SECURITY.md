# Security policy

## Supported versions

Until 1.0, only the latest minor release receives security fixes.

## Reporting a vulnerability

Please do not open a public issue. Report it privately through
[GitHub security advisories](https://github.com/selcukmart/advanced-search/security/advisories/new)
or by email to martselcuk@gmail.com, with steps to reproduce and the affected
version.

You can expect an acknowledgement within a few days. Once a fix is released,
the advisory is published with credit to the reporter, unless you prefer
otherwise.

## Design notes

The bundle is built so that the common mistakes in search code cannot happen
by configuration:

- every value is a bound parameter, and column references come from the schema
  only, never from input;
- tenant isolation fails closed: without a tenant, no query runs;
- the saved-search endpoints refuse every write until the application
  configures a `WriteGuardInterface`.

A report that shows one of these guarantees failing is especially welcome.
