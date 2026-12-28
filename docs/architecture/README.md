# ARP-PHP architecture

This document describes the current source checkout, not a normative ARP release or a claim of full conformance.
ARP-Contract owns the technology-neutral specifications; this repository implements PHP behavior against pinned
revisions ([dictionary](../../contract.ref), [read](../../listget-contract.ref), [write](../../write-contract.ref)).

## Components and boundaries

| Component | Source | Responsibility |
| --- | --- | --- |
| Scalar dictionary | [src](../../src/) | `Source`, `CatalogBuilder`, `BuildResult`, `Catalog`: explicit sources, validation and immutable catalog snapshots. |
| CDS resolution | [src/Cds](../../src/Cds/) | `ReadResolver` resolves physical, logical and projection metadata against the dictionary. |
| Application configuration | [src/Configuration](../../src/Configuration/) | `ApplicationFiles`, `Connections`, `ApplicationCatalog`, `Publications`: discovery, trusted bindings, generations and publication. |
| Physical metadata | [src/Cds/Physical](../../src/Cds/Physical/) | Observation interfaces, catalog and optional persisted observation through `PersistedPhysicalProvider` and `FilePhysicalStore`. |
| Operation hosts | [src/Cds](../../src/Cds/) | `ListGetHost` and `CrudHost`: neutral operation execution through reader and writer ports, with authorization and write preconditions. |
| SQL adapters | [providers](../../providers/) | Shared SQL reading infrastructure and database-specific observation/read adapters. MariaDB also supplies a record writer. |
| API metadata | [CrudApiProfile](../../src/Cds/CrudApiProfile.php) | Target and metadata exposure derived from publication, resolved metadata, authorization and executor capability. |
| Seed loading | [src/Cds/Seed](../../src/Cds/Seed/) | CSV parsing and seed loading for explicitly supplied data. |
| HTTP composition | [demo](../../demo/) | Local HTTP transport, server-owned registry, connection factories and demonstration resources. |

## Dependency and execution flow

The dictionary and pure metadata resolver do not require a database or HTTP framework. The application supplies
configuration and trusted provider registrations. Physical observation is an adapter responsibility, not a client
request capability. The resolved catalog combines dictionary, physical, logical and projection metadata.

Publication identifies eligible targets and operations; it is not authorization. Hosts apply current access policy
and delegate execution through `RecordReader`, `RecordWriter` and `WriteTransaction`. The API profile also checks
executor capability before exposing operations. The demonstration composes these pieces and handles HTTP transport.

The shared SQL reader is used by MariaDB, MySQL, PostgreSQL and SQL Server adapters. Do not infer write support for
all four from their read support: the current concrete writer is MariaDB. See the [acceptance evidence](../conformance.md)
for the tested scope and historical revisions.

## Ownership and extension

The consuming application owns identity, authorization policy, connection factories, physical bindings and transport
composition. Clients cannot select arbitrary tables, credentials or filesystem paths through the demo API.
Internal parser, scalar and numeric helpers are not supported extension APIs. The Composer namespace layout retains
`Alxarafe\Arp\Dictionary` for the core, including its CDS and configuration subnamespaces; physical and SQL providers
have separate namespace mappings. See [composer.json](../../composer.json) for the actual mappings.

No UI framework is required. The HTTP demonstration is not a production server or a replacement for ARP-Contract.

## Further reading

- [Public guides](../public/README.md)
- [Quality and implementation evidence](../qa/README.md)
- [Original dictionary architecture](../history/dictionary-architecture.md) (historical)
