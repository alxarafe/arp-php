# Changelog

This file records notable changes to ARP-PHP. Entries under Unreleased describe the source tree, not a published
package. Contract versions and historical acceptance results are recorded separately in [conformance](docs/conformance.md).

## Unreleased

### Added

- Experimental MySQL-family catalog discovery and offline physical transformation for development tooling.
- Experimental discovery retains native table properties and additional column catalog attributes.
- Experimental discovery retains native column defaults and generation expressions.
- Experimental discovery retains native CHECK clauses and referential constraint actions.
- Experimental discovery retains native index ordering, visibility and additional catalog attributes.

- Scalar dictionary validation and exact numeric handling, CDS resolution and physical metadata observation.
- Neutral LIST/GET execution and SQL read providers for MariaDB, MySQL, PostgreSQL and SQL Server.
- MariaDB CRUD execution and CSV seed loading.
- Application configuration, metadata discovery, minimal CRUD metadata and declarative publication.
- Explicit source composition for observed physical catalogs.
- Optional PHP host assertions of exact publication field membership.
- Generic local CRUD HTTP demonstration with two declarative resources: `demo.items` and `demo.customers`.
- Public documentation, bilingual getting started, architecture and quality indexes, and contribution guidance.

### Changed

- Development targets PHP 8.5 (minimum); core and MariaDB checks also pass on PHP 8.6.
  Symfony YAML remains at 8.2. Other SQL providers are qualified separately.
- Contract revisions are pinned independently by the repository reference files.
- Documentation follows the Alxarafe governance standard; earlier descriptions are retained as historical evidence.

No ARP-PHP release or publication is asserted by this initial changelog. Consult the repository's actual release
and tag history before assigning entries to a version.
