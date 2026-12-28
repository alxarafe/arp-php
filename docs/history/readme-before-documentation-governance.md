> Historical snapshot; not current usage instructions. / Documento histórico; no es una guía vigente.

[Spanish version](readme-before-documentation-governance-es.md)

# ARP PHP dictionary and CDS read metadata

Standalone Composer library implementing the approved, unpublished ARP-DICT-001
candidate (`arp.dictionary/v1`), with all 11 scalar types and exact INTEGER capacities. No ERP, web framework,
HTTP, SQL, ORM or persistence is required.

**PHP 8.6 is the minimum supported version**, with no upper-version restriction in Composer. PHP 8.5 and earlier are
unsupported. Development and acceptance target PHP 8.6; later versions are permitted but are not automatically certified
without tests. The only direct
runtime dependency is the independent `symfony/yaml` 8.2 component, not Symfony's
framework. Its transitive dependency is `symfony/polyfill-ctype`. JSON, exact numeric arithmetic and portable
patterns are implemented in this library; no BCMath or GMP extension is required.

## Public API

```php
use Alxarafe\Arp\Dictionary\CatalogBuilder;
use Alxarafe\Arp\Dictionary\Source;

$source = new Source('module.catalog', 'package:dictionary.json', 'json', <<<'JSON'
{"apiVersion":"arp.dictionary/v1","elements":[
  {"id":"finance.amount","type":"DECIMAL","constraints":{"precision":18,"scale":2}}
]}
JSON);

$build = (new CatalogBuilder())->buildCatalog([$source]);
if (!$build->isValid()) {
    // $build->issues includes contract codes and trusted source provenance.
    // $build->catalog is null: no partially built catalog is exposed.
    return;
}
$catalog = $build->catalog;
$resolved = $catalog->resolve('finance.amount');
$descriptor = $resolved['descriptor']; // detached object; constraints is always an object
$result = $catalog->validate('finance.amount', '1.2300');
// ['valid' => true, 'normalizedValue' => '1.23', 'issues' => []]
```

`Source` holds immutable bytes and opaque provider/source identities. Applications
supply explicit snapshots, including bytes obtained by their own file/package
adapters. This dictionary API performs no discovery or I/O. The optional application loader below reads trusted files.

`CatalogBuilder::buildCatalog(iterable<Source>): BuildResult` validates the complete
selection and rejects duplicate IDs. It returns either one immutable `Catalog`
or issues with no catalog. Definition errors stop at the first defect; the
contract deliberately does not require global ordering or accumulation.

`Catalog::resolve(string): array` returns `valid`, `issues`, and `descriptor` on
success. Unknown IDs return `DICTIONARY_ELEMENT_NOT_FOUND`.
`Catalog::validate(string, mixed): array` accepts the contract's portable values:
booleans for BOOLEAN and strings for all other types, including integers and
DECIMAL. Failure never contains `normalizedValue`. Constraint issues follow the
contractual order. No truthiness, trimming, rounding or native numeric coercion.

`Catalog::ids()` enumerates IDs in ascending ASCII order.
`Catalog::provenance(id)` returns detached diagnostic metadata or null.
`Catalog::descriptorJson(id)` exports the exact portable descriptor, or null for
an unknown ID. For metadata integers outside PHP's native range, `resolve()`
exposes an immutable `ExactInteger` with decimal `__toString()`; use
`descriptorJson()` to preserve the JSON number kind when exporting descriptors.

Snapshots have no active global registry. A consumer publishes a successful build
by replacing its own catalog reference; on failure it can retain the previously
identified generation. Different application/tenant contexts hold independent
catalogs. Mutating a returned descriptor cannot affect validation.

## Intake and limits

Accepted encodings are explicitly `json` and `yaml`. UTF-8, a single root object,
closed document/element shapes and duplicate-key rejection are enforced before
publication. Numeric constraint strings must be quoted in either encoding.

YAML implements the mandatory ARP portable profile: block/flow maps and sequences,
one-line plain/single/double quoted scalars, JSON-compatible double-quote escapes,
and literal/folded blocks (`|`, `>`, clip/strip/keep, inferred indentation).
Only lowercase `null`, `true`, `false` and JSON numeric lexemes resolve implicitly;
dates, `yes/no/on/off`, `012`, `+1` and other plain spellings stay text. Tags,
directives, aliases, anchors, merges, duplicate keys, multiline plain/quoted scalars,
YAML-only escapes and explicit block indentation indicators are rejected.

Default limits: **1 MiB per source, 2048 elements per source, collection depth128**
(root collection is level1). Byte/element limits can be customized with
`new CatalogBuilder(maxDocumentBytes: ..., maxElementsPerSource: ...)`.
Source number tokens are limited to256 ASCII characters, absolute exponent128 and
absolute magnitude strictly below10^128, before native numeric conversion.
Admitted numbers retain mathematical precision and JSON Number kind. Numeric
constraint strings retain their independent4096-digit limit, as do the existing
512-character pattern and4096-code-point pattern-input ceilings.
Resource violations return `DICTIONARY_LIMIT_EXCEEDED`; unsupported syntax returns
`DICTIONARY_DOCUMENT_INVALID`.

## Reproduce acceptance tests

`contract.ref`, `listget-contract.ref` and `write-contract.ref` pin the normalized metadata contract tree
`4e15c64c3e0cee881003d8bf6f41e09aafff415b` (META-001 and META-002A).
META-002B2 implements the pinned configuration/discovery candidates through
`Alxarafe\Arp\Dictionary\Configuration\ApplicationCatalog($canonicalApplicationRoot, $registry, $writeOperations)`.
Call `load()` explicitly at startup; `resolve()` reuses the accepted snapshot (or loads once).
`config/databases.yaml` is required. Missing `physical-bindings.yaml` means empty bindings;
missing `metadata-discovery.yaml` means `roots: [metadata]`. Present invalid or inaccessible files fail.
The registry maps opaque settings references to `['driver' => string, 'factory' => Closure]`.
The factory receives `(string $physicalId, array $target)` with separate connection/table/database/schema components;
it must apply supplied defaults/overrides or fail. Secrets and provider defaults belong to this trusted application code.
There is no variable interpolation or automatic publication. A failed `load()` throws `ConfigurationFailure`
and preserves the previous snapshot and generation. Without a previous snapshot startup fails.
The host must serialize access and keep the canonical application tree stable during loading, for example by using
an immutable deployment snapshot. Dynamic reload is outside this increment.

The CRUD demo uses `demo/application/` (including default discovery) and retains its explicit target registration.
`ARP_DEMO_APPLICATION_ROOT` can select another trusted application root inside its container.
Internal `Cds` namespaces and public identities remain unchanged. See
[implementation and Docker evidence](../conformance.md#arp-meta-002b2--configuration-and-discovery).
[ARP-INTEGER-002](../integer-002.md) documents the incompatible type replacement, verified capabilities
and remaining limitations. Earlier candidate/tag results remain historical evidence; no release is created here.
Tests read its original manifest and fixtures directly; expected outcomes are
not copied into this repository. The runner rejects a different SHA or edited
contract inputs. A deliberately unpaired surrogate fixture is represented as
invalid UTF-8 bytes at the PHP value boundary, without changing its expectation.

Use an independent checkout of that contract commit and set its path:

```sh
composer install
ARP_CONTRACT_PATH=/path/to/pinned/arp-contract \
  ARP_WRITE_CONTRACT_PATH=/path/to/pinned/arp-contract composer test
ARP_CONTRACT_PATH=/path/to/pinned/arp-contract composer test:structure
```

The structural command needs Python 3 with the contract's `tools/requirements.txt`.
It runs the contract's own schema/integrity checks and checker regression tests;
these are separate from PHP semantic conformance.

A local PHP 8.6 image can run Composer and PHP tests in an isolated
container, without launching or modifying `arp-php-test` or any database:

```sh
docker run --rm --user "$(id -u):$(id -g)" \
  -v "$PWD:/app" -w /app arp-php-test-app:latest composer install --no-interaction

docker run --rm --network none --user "$(id -u):$(id -g)" \
  -v "$PWD:/app:ro" -v /path/to/pinned/arp-contract:/contract:ro \
  -e ARP_CONTRACT_PATH=/contract -e ARP_WRITE_CONTRACT_PATH=/contract \
  -w /app arp-php-test-app:latest composer test
```

See [architecture](../architecture.md) and [acceptance evidence](../conformance.md).


## CDS read metadata

The pure resolver, generation publication API, exact shared scenarios and limits are documented in
[ARP-CDS-READ-002](../cds-read-002.md). This adds no HTTP, SQL, ORM or persistence dependency.

## Optional physical metadata provider

[ARP-CDS-READ-003](../cds-read-003.md) documents the independent real-database adapter, lazy generation,
explicit invalidation, optional physical YAML persistence/recovery, isolated Docker tests and the minimal
LIST/GET decisions still pending.
The pure dictionary/CDS resolver remains usable without SQL, HTTP, ORM or the adapter driver.

## LIST/GET with PDO and MariaDB

Neutral reads and the optional MariaDB 12.3 provider are described in
[docs/sql-php-001.md](../sql-php-001.md), including database-free tests and optional real integration.
That report preserves earlier evidence. The [INTEGER matrix](../integer-conformance.json)
records the earlier coverage of the 93 vectors also present at the current `listget-contract.ref` revision.

## Code style

PHP code follows PSR-12. Configuration is in `phpcs.xml.dist` and editor rules are in `.editorconfig`:

```sh
composer lint   # check PSR-12
composer fix    # apply automatic fixes
```

## Candidate managed writes on MariaDB

[ARP-CRUD-001B](../crud-001b.md) implements a real CREATE/UPDATE/DELETE path over the existing `demo.items`
definitions, catalog and LIST/GET providers. Writes use parameters, owned transactions, per-field UPDATE checks
and read-bound DELETE evidence. The [historical INTEGER matrix](../integer-conformance.json) distinguishes
52 native shared write cases from 65 unexecuted vectors. The
[earlier matrix](../crud-conformance.json) remains historical evidence.
INTEGER supports signed/unsigned 8/16/32/64-bit capacities without aliases; complete CRUD conformance is not claimed.
Run `providers/crud-docker.py` against the clean revision in `write-contract.ref` for reproducible isolated tests.

## Initial CSV loading for the demo

[ARP-SEED-001](../seed-001.md) adds `CsvTable` and `CsvSeedLoader` to prepare `demo.items` from UTF-8 CSV
with a header, configurable separator, quoted fields and exact values. Complete prevalidation reuses
`CrudHost` CREATE without DML; loading uses the existing managed CREATE path.

```bash
export ARP_WRITE_CONTRACT_PATH=/path/to/pinned/arp-contract
export ARP_DB_PASSWORD='...'
php demo/seed/prepare.php --database=arp_seed_demo --host=127.0.0.1 --user=root
composer test:seed
```

Preparation only accepts `arp_seed_*` databases, creates the schema using the contract's example SQL and drops
only the newly created database on failure. A second execution neither duplicates nor deletes records.

## Separation of CRUD and SQL tests

[ARP-TEST-002](../test-002.md) closes the two core discrepancies without changing the neutral contract.
The [updated matrix](../test-002-conformance.json) records 96 generic CRUD and 49 LIST/GET passes,
without exceptions or tolerance options. `composer test:core` is strict and mandatory in CI.
The [ARP-TEST-001 inventory](../test-001-inventory.json) preserves the separation between core, adapter and
integration; its earlier matrices and gaps remain historical evidence.

## Minimal declarative CRUD metadata

ARP-META-003B uses contract `e8e4aa55d818640c86e45e4ec37ae0761c5a3783`. A logical definition needs only
`apiVersion: arp.logical/v1` and `id`: omitted `physical` uses `id`, and omitted `fields` means no specializations.
Projection `fields` remains explicit and ordered. Omitted `operations` declares the five basic CRUD operations
on a direct projection, or inherits the source operations on a derived projection; `[]` declares none.
Null and derived field/operation expansions are rejected. Publication, provider capability and authorization
remain explicit and independent. The read-only resolver still rejects candidate write operations.

`demo/application-minimal` demonstrates this without a dictionary or presentation file. Run
`demo/crud-run check-minimal` for the HTTP/MariaDB checks; `check` keeps the previous explicit metadata checks.
`composer test:minimal-crud` runs the 27 shared fixtures. See [acceptance evidence](../conformance.md).

## Declarative publication

ARP-META-006B pins contract `d7a6d289d3f4a74a229ea62b742d42a2d3e10f26`.
`config/publications.yaml` uses `apiVersion: arp.publications/v1` and a `publications` map keyed by public target.
Each entry optionally selects `projection` (default: target ID) and `operations` (default: resolved projection
operations). Explicit operations may only reduce that set; `[]` allows none. Fields retain projection order.
An absent file publishes nothing. Invalid loads retain both the previous catalog and its target registry.
`ApplicationCatalog::targets()` supplies host registrations; hosts enforce publication in addition to technical
activation and current application authorization. Publication grants neither capabilities nor permissions.
Both demo configurations now publish `demo.items` declaratively. `composer test:publications` verifies the 27
shared publication fixtures plus atomic reload and host access checks. HTTP routes and database isolation remain
unchanged. No RBAC, authentication system, automatic publication or cross-database routing is introduced.

## Generic CRUD HTTP profile

ARP-API-001/002B implements `arp-demo-php-crud/2` against contract
`e096085177d59b02a997e8a9528dc784cd2af823`. Authenticate every CRUD request with the existing in-memory Bearer:
`GET /demo/crud/targets`, `GET /demo/crud/metadata?target=<public-target>` and `POST /demo/crud/invoke`.
Metadata requires an explicit public target and returns `arp.metadata/v1`; the catalog returns `arp.targets/v1`.
`/demo/info` advertises `crud.targets`, `crud.metadata`, `crud.invoke` and `crudProtocol`.

`CrudApiProfile` derives ordered fields, identity, exact constraints and per-field capabilities from the resolved
model. It intersects declaration, publication, trusted technical evidence and current authorization, and requires
GET for write reconciliation. Presence follows the executor's explicit-input/verified-null-omission rule;
unverified defaults never grant CREATE. Provider probes execute bounded reads and transactions without DML.
The generic transport contains no entity-specific fields; `demo/crud-composition.php` owns the seed resource,
connection and authorization restrictions. Partial projection authorization, cross-request opaque references,
generated identities and compound writes remain disabled. UPDATE baselines, DELETE consent and uncertain-write
recovery retain the existing guarantees. See [acceptance evidence](../conformance.md).

Run `composer test:api` inside the PHP Docker runner with the pinned contract mounted, and use
`demo/crud-run check` / `check-minimal` for real HTTP. Both PHP and HTTP test clients execute in Docker;
the host launcher only orchestrates isolated containers. The 43 contract oracle vectors are structural/semantic
fixture checks, separate from runtime capability evidence.

## Second declarative CRUD resource (ARP-MVP-001A)

The MariaDB demo publishes `demo.items` and `demo.customers` through the same generic CRUD API.
Customers uses a manually assigned INTEGER primary key `id` and a required STRING `name` of at most
100 characters. Only logical, projection and publication declarations are needed; physical metadata
comes from MariaDB. No entity controller is added. A targeted resolver fix accepts an authored STRING
`maximumLength` in the minimal CRUD profile and rejects lengths exceeding observed storage capacity.

`demo/seed/customers.sql` explicitly provisions three customers alongside the unchanged 30 items.
Provisioning runs only in the owned `arp_seed_` database; repeating preparation preserves existing tables
and rows. `demo/crud-resources.php` independently grants physical resources, operations and fields.
Publication grants no permissions, and requests cannot supply connections or physical locators.

Run `ARP_WRITE_CONTRACT_PATH=/path/to/pinned-contract python3 demo/crud-run check-resources`
for affected Docker HTTP/MariaDB checks, or `check-minimal` for the minimal application variant.
Both commands stop their isolated containers in `finally`. See [demo instructions](../../demo/CRUD.md).