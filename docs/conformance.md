# ARP-DICT-001 PHP acceptance evidence

**Nota de alcance:** este documento registra la implementación y evidencia anteriores a INTEGER.
[ARP-INTEGER-002](integer-002.md) y su [matriz](integer-conformance.json) describen el candidato activo;
las cifras, tipos y revisiones originales que siguen se conservan como evidencia histórica.

## ARP-API-001/002B — Generic CRUD HTTP profile

The active three contract pins are `e096085177d59b02a997e8a9528dc784cd2af823`.
The implementation follows `docs/features/arp-api-001-002a.md`, `schemas/api/v1`, `fixtures/api/v1`
and `examples/api/v1` at that revision. Earlier sections below retain their historical pins and results.

`CrudApiProfile` derives neutral catalog/metadata documents from resolved projections/models and existing
registrations. The metadata schema is copied byte for byte and validates generated documents before exposure.
Declaration, publication (`PublishedTargets`), executor activation, trusted provider evidence and current policy
intersect. The existing all-fields read requirement is preserved; partial projection authorization never publishes
an unexecutable read. Field order, key order, exact decimal constraint strings, per-field write permissions and
explicit CREATE presence are preserved. Internal projection/physical identifiers and storage-only constraint
members are omitted. Missing and unauthorized targets both produce the same generic unavailable response.

Presence is based on the executor's actual omission behavior: every key requires input, even nullable keys;
a nullable non-key may be omitted because CrudHost explicitly supplies null. Defaults, generated/server values
and hidden required fields have no new evidence mechanism. CREATE is removed if required input is unavailable;
all writes require complete authorized GET for baseline, consent and recovery. DELETE additionally requires all
model fields to be displayed. Opaque HTTP identities, generated identities and compound writes are disabled.
Compound component identity remains supported by the read provider within its existing INTEGER key bounds.
Metadata probes perform bounded provider reads and provider transactions with a no-DML callback, followed by
checked cleanup/rollback. They never call insert/update/delete or validate a fabricated CREATE candidate.

The three routes expose `arp-demo-php-crud/2`; target selection is mandatory and unknown/duplicate query
parameters are rejected. Catalog/metadata are direct `arp.targets/v1` / `arp.metadata/v1` documents. The HTTP
extensions preserve pagination bounds, partial UPDATE baselines/reload, and DELETE complete-value consent.
`/demo/info` adds `crudProtocol` and `crud.targets`. Every CRUD route requires Bearer, uses no-store (including
CORS rejections), and retains existing exact-origin, JSON, body-size and loopback restrictions. Invocations still
use CrudHost/ListGetHost, provider results/diagnostics and the existing uncertain-write semantics. The transport
`demo/crud.php` contains no concrete target, entity or field names; seed ownership and resource restrictions live
in `demo/crud-composition.php`.

Docker evidence (PHP 8.6, MariaDB 12.3):

| Verification | Result and scope |
|---|---|
| Contract `tools/check_api_draft.py` | 43/43 original API vectors; static document/evidence oracle only |
| `composer test:api` | Generated neutral schemas, public alias independent of projection/entity, operation/field restrictions, denied/unknown equivalence, revocation, technical failure, presence and identity gates |
| Affected PHP suites | discovery, publications (27 shared), minimal-crud (27 shared), listget, crud (14 codec + 76 UPDATE references), cds-read and core |
| `providers/crud-docker.py` | 46/117 native shared write vectors, 22 native evidence groups; INTEGER 178 assertions; seed preparation/foreign-database isolation |
| `demo/crud-run check` and `check-minimal` | 62 real HTTP requests per composition, five operations, exact values, partial UPDATE, conflicts, DELETE consent, authentication/query/CORS errors, no-store, 30 seed rows preserved in each |
| Demo isolation/discovery | Seven resource rejection cases and actual MariaDB configuration/discovery in both compositions |
| PHPCS / `git diff --check` | Passed |

The 43 fixture vectors describe a broader neutral contract than this enabled HTTP profile. Positive cases for
verified server values, hidden server values, opaque identities and generated identity describe contractual
possibilities only. Deterministic unit models test nullable presence and compound identity ordering; they do not
certify SQL support for arbitrary models. Runtime evidence accredits the explicit INTEGER identity and
INTEGER/STRING/TEXT execution paths already supported by the provider, with the original concurrency limits
(including A→B→A), uncertain outcomes and mandatory reconciliation. No general idempotency, automatic retry,
new authorization language, hidden-state DELETE proof or unknown server default is claimed.

Reproduce using the pinned contract checkout without changing other repositories:

```sh
# In the PHP 8.6 Docker runner, with the pinned checkout mounted at /contract:
ARP_CONTRACT_PATH=/contract ARP_WRITE_CONTRACT_PATH=/contract composer test:api
# Run other affected scripts listed above and composer lint in the same container.
# On the host, orchestration only; PHP and HTTP clients run inside Docker:
ARP_WRITE_CONTRACT_PATH=/path/to/pinned-checkout python3 demo/crud-run check
ARP_WRITE_CONTRACT_PATH=/path/to/pinned-checkout python3 demo/crud-run check-minimal
python3 providers/crud-docker.py --contract /path/to/pinned-checkout \
    --output /tmp/new-api-report --php-image arp-cds-read-003-php-test:php86-local
```

No browser tests, general audit, Angular/AUR work, new engines, DDL generation, migrations, RBAC,
META-004/005, release, push, PR, merge or tag are part of this implementation.

## ARP-META-006B — Declarative publication

All three `.ref` files pin `d7a6d289d3f4a74a229ea62b742d42a2d3e10f26` (META-006A, A14/A15, P02/D04).
The publication schema is copied byte for byte. `Publications` validates references and operation subsets against
resolved projections and derives ordered fields without duplicate declarations. `ApplicationCatalog` accepts the
catalog and target registry only after all validation succeeds. Missing configuration produces an empty registry;
empty/null documents, unknown properties, duplicates, missing references and operation expansions are rejected.
`PublishedTargets` restricts both existing hosts on every request, including registrations retained across reloads.
Trusted executor activation and the existing per-request authorizer remain independent and mandatory.

Docker verification: 27 shared publication fixtures (25 documents and two duplicate-key YAML sources), shared
YAML example, atomic reload/registry retention, absent configuration, manipulated writes, standalone LIST/GET
restrictions and denied authorization. A non-root run also covers the discovery access-denial cases.
Affected suites: discovery, minimal-crud, cds-read, listget, crud and core-contract; PHPCS and `git diff --check`.
Both demo configurations obtain registrations from YAML, preserving HTTP and owned-database restrictions.
`demo/crud-run check` and `check-minimal` each pass 52 real HTTP/MariaDB requests and preserve 30 seed rows;
the original demo also passes the dictionary HTTP checks. Both pass seven resource-isolation rejection cases
and real MariaDB configuration/discovery checks.
No general audit, browser tests, RBAC, user management, permission DSL, automatic publication, cross-database
routing, new HTTP contract or META-004/005 work is included. Historical evidence below retains its original pins.

## ARP-META-003B — Minimal declarative CRUD metadata

The three `.ref` files now pin `e8e4aa55d818640c86e45e4ec37ae0761c5a3783` (META-003A).
Implements A07, A09, A12 and A13 within the existing runtime profile. Logical/projection schemas are copied
byte for byte from that revision; their IDs and apiVersion values are unchanged.

`ReadResolver` owns logical specialization and operation defaults. `ApplicationCatalog` reuses its physical-ID
selection when collecting registered observation providers, after authoring schema validation. Omitted logical
`physical` uses `id`; omitted `fields` means an empty specialization map. Direct projections without `operations`
declare LIST/GET/CREATE/UPDATE/DELETE; derived projections inherit their resolved source, including an empty set.
Explicit `[]` declares none. Sources resolve before operation checks; null, missing references, cycles, unknown
fields, invalid overlays and derived expansions remain rejected. Projection field order remains declared order;
internal compiled model fields retain their existing canonical order. Caller documents are not mutated.

The new `demo/application-minimal` contains only connection configuration, a two-property logical definition,
and a projection with explicit fields and no operations. It needs no dictionary or presentation file. The original
demo metadata remains unchanged. Both use the same server composition, explicit target registration, field/operation
allowlists, authorizer, observed PK, MariaDB readers/writers and HTTP routes. No discovery-based publication is added.
The minimal rating domain comes from observed signed TINYINT (-128..127); the previous demo's explicit 0..10
specialization still applies there. Inference is physical evidence, not a portable authored business domain.

Verification exclusively in Docker (PHP 8.6.0; MariaDB 12.3):

- `composer test:minimal-crud`: **27 unchanged shared META-003A fixtures**, exact schema parity, detached input,
  restricted/empty inheritance, projection ordering and rejection codes. Adding a private physical column with
  logical `fields` omitted does not change either public projection. Read-only profile rejects default writes.
- `composer test:discovery`, as the host's non-root UID: **11 shared vectors and 28 rejection/atomicity cases**.
- `composer test:cds-read`: **80 resolution and 11 intake cases**, existing explicit documents, immutable results,
  generations, budgets and 64/65 projection-chain boundary.
- `composer test:listget`: neutral host, exact tokens, authorization, generation, cleanup and PDO bool regressions.
- `composer test:crud`: **14 shared codecs and 76 unchanged UPDATE references** at the updated reviewed pin.
- `composer test:conformance`: **428 scalar cases**, no failures, using the new contract pin.
- `demo/crud-run check-minimal`: **52 actual HTTP/MariaDB requests**, five CRUD operations, persisted cross-request
  reads, UPDATE conflicts, DELETE confirmation conflicts, invalid values and hostile/unauthenticated requests;
  all **30 seed rows preserved**. Demo resource isolation and real configuration/discovery checks passed.
- `demo/crud-run check`: the same **52 HTTP/MariaDB requests** with original explicit metadata, plus dictionary HTTP
  checks (18 elements, 17 original type vectors); resource isolation and configuration/discovery passed.
- `composer lint`: **95 PHP files**, no errors. `git diff --check` passed.

For HTTP verification the runner itself and Python HTTP clients also ran inside a temporary Docker image,
with the Docker socket and canonical read-only contract checkout mounted. Owned database/application containers
and networks were removed by the existing runner after each run. No browser tests or unrelated provider suites ran.

Limits: no META-004/005, layouts, new DDL/provider, Angular/AUR change, automatic publication, dependency/version
change or cross-provider certification. Existing identity, write representability and authorization guarantees
remain in force; candidate operations alone never enable a capability. Historical sections below describe their
original pins and evidence, not the current pin. The adjacent contract repository was read only and remains clean.

## ARP-META-002B2 — Configuration and discovery

Implements only META-002A from the unchanged three `.ref` pins at `4e15c64`.
The sections below retain historical evidence, including capabilities that were pending at B1.
No contractual incompatibility requiring a new decision was found. The configuration schemas are copied byte for byte
into `src/Configuration/schemas/`; the new test verifies them against the pinned checkout.

New classes in `Alxarafe\Arp\Dictionary\Configuration`:

- `Connections`: validates versioned config, all binding connections (including unused bindings), registry entries,
  primary/explicit selection, independent overrides, settingsRef fallback and separate physical components.
- `ApplicationFiles`: confines traversal to explicit relative roots; rejects symlinks in path components and every entry,
  including broken links and ignored extensions. Enumeration, stat and read failures abort the whole candidate.
  Optional config defaults activate only for a genuinely absent final entry.
- `ApplicationCatalog`: parses authoring snapshots, indexes typed identities, obtains provider observations and accepts
  a complete valid candidate atomically. Failed explicit loads preserve the previous result and generation.
- `ConfigurationFailure`: sanitized failures without configuration contents, credentials or provider exception messages.

`Internal\Schema` is the existing schema interpreter extracted from `ReadResolver`, shared without changing its rules.
Reused: `Source`, `Parser`, `CatalogBuilder`/`Catalog`, `ReadResolver`, `ReadPublication`, `PhysicalCatalog`, existing
`PhysicalObservationProvider` implementations, MariaDB reader/writer and `CrudHost`/`ListGetHost`.
Dictionary IDs remain element IDs; equal IDs in different types are allowed. Reference/cycle/constraint validation
remains in the existing resolver. Physical authoring is rejected; observations come only from registered providers.

The demo now owns `demo/application/config/databases.yaml` and the three original authoring documents copied from the
pinned demo. It uses the default metadata root and external primary factory with provider database fallback.
Its target/field/operation registration, authorization and HTTP behavior remain explicit. No generated physical files,
new dependencies, DDL, namespace migration, public versions or automatic target publication are introduced.

Docker verification (PHP 8.6.0; MariaDB 12.3):

- `composer test:discovery`, run as UID 1000: all **11 original shared resolution fixtures**, primary/alternative,
  registry fallback, default root, overlapping roots, JSON/YML, typed IDs and **28 rejection/atomicity cases** passed.
  Includes duplicates in all authoring types, unknown/physical formats, dictionary/model references, cycles,
  missing connections/registry/provider, invalid/missing config and roots, access failures and symlinks.
  Each rejection is checked both with and without a previously accepted catalog.
  Root bypasses mode bits; the runner explicitly reports four access cases as unexecuted when run as root.
  The recorded acceptance run executed all four as non-root.
- Directly affected suites passed: `test:cds-read` (80 resolution and 11 intake vectors plus existing boundary groups),
  `test:runtime` (25 groups), `test:listget`, `test:crud` (14 codecs and 76 UPDATE references), `test:seed` (11 groups).
- `tests/discovery-mariadb.php`: real primary composition, alternative registry connection explicitly selecting
  the **same MariaDB database**,
  introspection, missing SQL resource and factory failure preserving the accepted catalog passed.
  `demo/crud-run check` now includes this integration after seeding its isolated database.
- Dockerized `demo/check-crud-http.py`: **52 actual HTTP/MariaDB requests**, five CRUD operations and 30 seed rows
  preserved. Dockerized `demo/check-http.py`: dictionary host, 18 elements, 17 original type vectors, exact numbers,
  Unicode/JSON, errors, limits and restricted CORS passed. Owned containers/network/volumes removed afterwards.
- PHPCBF applied only to changed PHP files; full PHPCS and `git diff --check` passed.

Reproduce the generic checks in the project's PHP 8.6 test image, with the repository mounted at `/app` and the pinned
contract mounted read-only at `/contract`, using `--user 1000:1000`, `ARP_CONTRACT_PATH=/contract` and
`ARP_WRITE_CONTRACT_PATH=/contract`. Run the listed Composer scripts and `composer lint` there.
The HTTP check clients can run in `python:3.12-slim` with host networking against the loopback-only demo.

Limits: the trusted host must serialize loads and guarantee a stable canonical application tree throughout each load
(e.g. immutable deployment snapshot). Registry factories must apply supplied components or fail; engine-specific
namespace mapping remains in the adapter composition. No dynamic reload, META-003 optional logical grammar, new
engines or browser tests. Credentials remain in the external registry and the runner's private ephemeral environment.
Only MariaDB receives live database evidence in this increment; shared resolution fixtures cover engine-neutral rules.
The alternative connection evidence is introspection through another registry entry against the same MariaDB database.
It does not establish simultaneous CRUD across independent databases or different engines.
**Pending:** CRUD operation routing by connection; readers/writers still use the demo's fixed connection.

### Targeted demo isolation correction

The original B2 factory accepted a configured database/schema/table beyond the resource checked by the ownership marker.
`demo/crud.php` now accepts only physical ID `demo.items`, connection `primary`, table `items`, and database/schema
components absent or exactly equal to the seed database already verified by `__arp_seed_owner`.
Every incompatible resource is rejected in the demo factory before observation or CRUD SQL against that resource.
The provider always receives the verified database. This restriction belongs exclusively to demo composition;
none of the generic configuration classes or connection-resolution rules changes.

Corrective verification in Docker: `tests/demo-isolation.php` accepts the explicitly configured owned resource and
rejects seven configurations before observation (connection/binding database override, schema override, consistent
foreign database/schema, another table, connection alias and abstract resource). The test selects a foreign database
without creating it; the factory-specific failure distinguishes rejection from an attempted introspection failure.
The existing MariaDB discovery integration and 52-request demo HTTP CRUD check passed; PHPCS checked only
`demo/crud.php` and `tests/demo-isolation.php`; `git diff --check` passed. No other suites were repeated for this correction.

## ARP-META-002B1 — Normalized contract paths

The three pins now adopt `4e15c64c3e0cee881003d8bf6f41e09aafff415b` (META-001 and META-002A).
Earlier revisions and results below remain historical. This adoption changes paths and revision guards only:

- `schemas/cds/` → `schemas/metadata/` and `fixtures/cds/` → `fixtures/metadata/`.
- Demo dictionary → `examples/demo/metadata/dictionary/demo.yaml`.
- Demo logical → `examples/demo/metadata/modules/demo/logical/items.yaml`.
- Demo projections → `examples/demo/metadata/modules/demo/projections/items-{public,summary}.yaml`.
- The physical-store symlink rejection test points at the illustrative MariaDB observation under
  `fixtures/metadata/v1/observations/`; it does not treat the fixture as a live database observation.

Affected PHP fixtures/loaders, provider tests, demo composition/seed scripts and integration guards use only the
normalized paths. CI already checks out commits from the `.ref` files, so no workflow changes are necessary.
The isolated persistence runner hashes the nested demo metadata tree recursively instead of the former flat directory.
PHP's embedded schemas, dictionary behavior, resolvers, providers, CRUD semantics and internal `Cds` names are unchanged.
META-002A's three configuration contracts remain candidates, not implemented PHP capabilities: no connection config
loader, metadata discovery, inferred defaults or automatic publication is added. Real physical data still comes from
existing providers; demo targets and connections remain explicitly composed by the trusted server.

Focused verification passed with PHP 8.6.0 and MariaDB 12.3.3, using the existing Docker mechanisms:

- `test:conformance`: 428 shared dictionary checks, zero failures.
- `test:cds-read`: 80 resolution and 11 intake cases, pinned-schema equality, source/column/chain budgets,
  order, immutability and generation checks.
- `test:crud`: 14 shared codec vectors and 76 unchanged UPDATE references.
- `test:seed`: 11 CSV intake, mapping, validation and exact-integer groups.
- `test:core`: 96/117 generic write and 49/93 generic LIST/GET vectors; no SQL evidence is inferred.
- `test:adapter-port`: 10 shared port obligations; `test:core-classification`: 29 targeted regressions.
- `providers/sql-listget-docker.py`: five physical observation scenarios plus nine additional cases,
  16 physical-store groups, recovery in another container with zero observations, composite/simple LIST/GET.
- `providers/crud-docker.py`: real CRUD, 10 adapter obligations, 46 shared native write vectors,
  concurrency/transaction regressions, INTEGER (178 assertions) and CSV seed persistence/isolation/repeatability.
- `tests/build-test-matrix.php`: fresh reports use the adopted pin; the checked-in INTEGER baseline retains its
  explicitly checked historical pin. All earlier native guarantees are preserved. Combined integrated coverage is
  53/117 write and 29/93 LIST/GET vectors; remaining vectors are unexecuted, not passes or complete conformance.
- `demo/crud-run check`: 52 real HTTP/MariaDB requests, 30 seed rows preserved, plus the existing dictionary HTTP
  checks (18 elements, 17 original type vectors, exact numbers, Unicode/JSON, errors, limits and restricted CORS).
- PHPCS with the configured ruleset: all 17 modified PHP files passed. `git diff --check` passed.

The contract checkout and inputs are read-only during tests. Reports are external temporary artifacts under
`/tmp/arp-meta-002b1-{core,reads,crud}`; historical versioned reports are not rewritten as new evidence.
The contract copy was made self-contained after Git alternates were unavailable inside Docker on the first attempt.
No functional incompatibility was found. No browser, Java/.NET, other database engines or full contract-side suite ran.
Connection/discovery execution remains pending META-002B work; this increment adopts paths only.

## PHP runtime support policy

PHP 8.5 is the minimum supported version (`composer.json`: `>=8.5`) and the primary development runtime.
Later versions are permitted by Composer but are not automatically qualified. MariaDB is the reference provider;
other SQL providers and their native drivers are optional and qualified independently. Docker is a test tool,
not a library installation requirement.

### Compatibility evidence — 2026-12-29

Contract pins: `e096085177d59b02a997e8a9528dc784cd2af823` (read, write and LIST/GET).

| Check | PHP 8.5.14 NTS | PHP 8.6.1 ZTS |
| --- | --- | --- |
| Clean Composer install, validation and platform requirements | PASS | PASS |
| PSR-12 (101 files) and `composer test` | PASS | PASS |
| MariaDB 12.3.3 CRUD, integer and CSV seed checks | PASS | PASS |
| MariaDB physical discovery, YAML persistence and LIST/GET | PASS | PASS |
| MySQL, PostgreSQL and SQL Server | Not rerun | Not rerun |

Both runs used independent source copies, locked dependencies and the existing provider runners.
Physical metadata recovery preserved the same YAML without new observations. The generic suite excludes
SQL-only vectors. The additional SQL image build encountered missing PECL on PHP 8.6; SQL Server driver
compilation was not reached. No new compatibility claim is made for other providers. Historical evidence
below remains valid for its original scope. HTTP demonstration and structural checks were not rerun
in this qualification.

## Historical PHP runtime support policy (2026-12-05, superseded)

The **supported minimum PHP version is 8.6** (`composer.json`: `>=8.6`); there is no upper-version constraint.
PHP 8.5 and earlier are **not supported**, even though the earlier PHP 8.4.26 and 8.5.11 execution results remain
recorded below as historical test evidence. Passing those historical tests does not extend the support policy.
PHP 8.6 was verified against the current contract pin and stable dependencies before this policy change.

This policy correction does not change the public API, scalar behavior, normative fixtures, or the contract pin.

## PHP 8.6 and stable dependency update — 2026-12-05

- Runtime: PHP 8.6.0 / Zend 4.6.0 CLI ZTS from the official `php:8.6-cli-bookworm` image.
- Dependencies: `symfony/yaml` 8.2.0, `symfony/polyfill-ctype` 1.37.0 and
  `squizlabs/php_codesniffer` 4.0.4; no beta, RC or development package is used.
- Contract pins are unchanged: `contract.ref`, `listget-contract.ref` and `write-contract.ref` still point to
  `e3c2c08c93add63faebbe011a7e8e1ec3eccff2c`.
- `composer test`: 428 shared contract checks and 25 runtime groups passed with zero failures.
- Native MariaDB 12.3 integration: CRUD, INTEGER and CSV seed suites passed without changing the engine version.
- `composer validate --strict`, `composer check-platform-reqs`, PHPCS PSR-12 (86/86 files), PHP syntax checks,
  `tests/structure.sh` (contract tools and 214 unit tests) and `git diff --check` passed.
- YAML intake was rechecked against the new parser: duplicate keys, including those whose previous value is
  `null`, are rejected; exact scalar, block and large-integer projections remain unchanged.

## Candidate v0.1.0-rc.1 validation — 2026-11-15

Candidate: annotated remote tag `v0.1.0-rc.1` in `alxarafe/arp-contract`.
Exact contract commit: `4c0f4bd0337c01c15a036910b6462e6f0e674927`.
Remote tag object: `192dc1ce0ceab1a2b2f4545a4e327cde2e0fc5d5`.
`git ls-remote` returned that tag object and the required peeled commit;
`git cat-file -t/-p` independently confirmed an annotated tag targeting a commit.
This records candidate validation, not a final release or package publication.

PHP `main` was clean, updated from origin with `git pull --ff-only origin main`
to `ca097104c1ce188f19410af74b2d65d9b9e939fe`, and the new branch
`release/arp-dict-001-v0.1.0-rc1` was created there. That implementation commit
contains the tested dictionary code; the RC validation commit only updates
`contract.ref`, `README.md` and this evidence. Its exact identity is available via
`git log -1 --format=%H release/arp-dict-001-v0.1.0-rc1` and the joint delivery report.
The strict runners already read `contract.ref`; no runner-code update was needed.
No production code, API, tests, fixtures or expectations were changed.

The candidate was checked out detached in `/tmp/arp-contract-rc1-php`, cloned
from the available contract object store. The original `arp-contract` repository
was not modified. The PHP runner checks the clone's exact HEAD and clean inputs.

| Execution | Shared | PHP-specific | Failures / omissions |
| --- | ---: | ---: | ---: |
| PHP 8.4.26 / Zend 4.4.26 CLI NTS | 327/327 | 25/25 | 0 / 0 |
| PHP 8.5.11 / Zend 4.5.11 CLI NTS | 327/327 | 25/25 | 0 / 0 |

All nine shared groups ran, including all four source descriptor projections.
The unchanged specific tests cover concurrency/interleaving, isolation,
immutability, resource boundaries, exact arithmetic, Unicode and security.
Contract structural/schema/fixture checks passed (inventory 327) and all **27/27**
contract-tool regression methods passed against the exact candidate checkout.
Composer validation and installed platform checks also passed.

Environment: Linux 7.0.0-43-generic x86_64 GNU/Linux; Python 3.14.4;
installed locked dependencies `symfony/yaml` 7.4.23,
`symfony/polyfill-ctype` 1.37.0 and `symfony/deprecation-contracts` 3.8.1.
The installed Composer was executed with PHP 8.3.35, as previously required by
its `Normalizer` dependency; semantic acceptance used PHP 8.4 and 8.5 directly.
No dependencies were changed and no test failures or contract inconsistencies arose.

Commands executed (from the PHP repository unless `git -C` is shown):

```sh
git switch main
git pull --ff-only origin main
test -z "$(git status --porcelain)"
git switch -c release/arp-dict-001-v0.1.0-rc1
git ls-remote git@github.com:alxarafe/arp-contract.git refs/tags/v0.1.0-rc.1 'refs/tags/v0.1.0-rc.1^{}'
git clone --no-checkout --shared /home/rsanjose/Desarrollo/Alxarafe/arp-contract /tmp/arp-contract-rc1-php
git -C /tmp/arp-contract-rc1-php checkout --detach 4c0f4bd0337c01c15a036910b6462e6f0e674927
git -C /tmp/arp-contract-rc1-php cat-file -t 192dc1ce0ceab1a2b2f4545a4e327cde2e0fc5d5
git -C /tmp/arp-contract-rc1-php cat-file -p 192dc1ce0ceab1a2b2f4545a4e327cde2e0fc5d5
ARP_CONTRACT_PATH=/tmp/arp-contract-rc1-php php8.4 tests/conformance.php
php8.4 tests/runtime.php
ARP_CONTRACT_PATH=/tmp/arp-contract-rc1-php php8.5 tests/conformance.php
php8.5 tests/runtime.php
ARP_CONTRACT_PATH=/tmp/arp-contract-rc1-php bash tests/structure.sh
php8.3 /usr/bin/composer validate --strict
php8.3 /usr/bin/composer check-platform-reqs
git diff --check
```

No push, merge, tag creation, package publication or consumer application change
was performed. Earlier evidence below is historical and uses its stated older pin.

## Revalidation and compact-block correction — 2026-11-15

Updated `main` from origin at `3799020` before this work. The requested branch
already existed at `0fef047` with identical files but a different history after
the upstream squash. It was preserved as
`archive/arp-dict-001-portability-002-0fef047`; the requested feature branch was
created from updated `main`. No merge, publication or history deletion was used.

The existing consolidated implementation already passed all **327 shared checks**.
Review found one additional YAML defect: when a compact sequence mapping begins
with a block scalar (`- description: |`), its sibling fields were treated as block
content by the lexical guard. Symfony then resolved those fields natively; for
example a following plain date label no longer remained text. The block boundary
now uses the mapping's indentation rather than the sequence dash's indentation.
The new regression covers literal/folded blocks, two compact spacing variants,
exact text projections, boolean kinds, forbidden anchors and numeric limits.
Public APIs, dependencies and exact arithmetic are unchanged.

Current verification supersedes the historical environment/counts below:

- PHP 8.5.11: **327/327 shared**, **25/25 runtime groups**, zero failures/skips.
- PHP 8.4.26: **327/327 shared**, **25/25 runtime groups**, zero failures/skips.
- `bash tests/structure.sh`: schema/fixture integrity PASS, inventory 327;
  independent checker regressions **27/27 PASS** at the pinned contract commit.
- PHP lint of every source/test file and `git diff --check`: PASS.
- `php8.3 /usr/bin/composer validate --strict` and `check-platform-reqs`: PASS.
  The system Composer under default PHP 8.5 fails because that CLI lacks
  `Normalizer`; running the same installed Composer under PHP 8.3 resolves the
  tooling issue without changing the library or its dependencies.

Files changed in this follow-up: `src/Internal/Parser.php`, `tests/runtime.php`,
`docs/conformance.md`. The contract remains pinned to
`2dde1a09780e29c7385606c5e018fa75a0808b68`; its inputs and expectations were not
modified. No other runtime implementation was consulted.

## Historical consolidated implementation evidence

Date: 2026-11-14. Branch: `feature/arp-dict-001-portability-002`.
Authoritative contract: `2dde1a09780e29c7385606c5e018fa75a0808b68`, recorded in
`contract.ref`. No release or publication is claimed.

| Shared group | Passed | Failed | Not executed |
| --- | ---: | ---: | ---: |
| Base catalog | 1 | 0 | 0 |
| Values | 136 | 0 | 0 |
| Definitions | 36 | 0 | 0 |
| Sources | 40 | 0 | 0 |
| Source descriptor projections | 4 | 0 | 0 |
| Patterns | 45 | 0 | 0 |
| Pattern samples | 21 | 0 | 0 |
| Catalog steps | 32 | 0 | 0 |
| Catalog descriptor projections | 12 | 0 | 0 |
| **Total** | **327** | **0** | **0** |

The runner reads the original manifest and fixtures directly, including all four
source descriptor projections. Its independent fixture-number reader preserves
JSON Number kind and compares canonical coefficient/exponent pairs mathematically;
booleans remain distinct. Expectations are neither copied nor generated by a
runtime implementation. The existing invalid-surrogate adaptation is retained.

## PHP-specific tests

**24 passed, zero failed, zero skipped**. All20 previous test groups remain,
with former rejection expectations for plain dates/legacy spellings and block text
updated because the consolidated contract explicitly requires accepting them.
Existing coverage includes defensive copies, atomicity, context isolation,
readonly sources, byte/element limits, JSON/YAML duplicate-null/escaped keys,
Unicode, bounded patterns, exact4096-digit arithmetic, numeric descriptor export,
and validation with all filesystem/network stream wrappers disabled.
New groups cover numeric token/exponent/magnitude boundaries including padded and
zero exponents, exact small fractions, YAML JSON escapes and clip/strip/keep blocks,
eight interleaved independent Fiber builds/validations, typed-key rejection, plain
text punctuation, compact-sequence indentation and preparse block-depth128/129.

## Environment and reproduction

Acceptance: PHP8.5.12 CLI/Zend4.5.12 and Composer2.11.2, existing image
`arp-php-test-app:latest`, isolated container, no network, read-only library and
contract mounts. Development also passed PHP8.5.11. No PHP8.4 execution.
Dependencies unchanged: symfony/yaml7.4.23, polyfill-ctype1.37.0,
deprecation-contracts3.8.1; no framework or infrastructure dependency added.

```sh
ARP_CONTRACT_PATH=/contract composer test
composer validate --strict
composer check-platform-reqs
find src tests -name '*.php' -exec php -l {} \;
git diff --check
```

Separately, the coordinating task ran the contract's `check_contract.py` and its
27 checker regression methods at the same exact commit: all passed, inventory327.
Those structural results are distinct from the actual PHP semantic run above.

## Contract observations and scope

No blocking contradiction or changed public API was required. YAML's native
Symfony implicit resolver is bypassed for scalar values: dates/legacy booleans
and numeric spellings otherwise differ from the common profile. Double quoted
strings are decoded using JSON escapes before Symfony sees marker strings; block
text is delegated to Symfony's mature indentation/folding/chomping implementation.
Exact source numbers are bounded before expansion, retaining the prior scalar
4096-digit arithmetic capability. Integer-number spellings1/1.00/0.1e1 compare
mathematically. No contract, Java, .NET, arp-php-test or application repository was
modified. No push, PR, tags, packages, database or application startup occurred.

## ARP-MVP-001A — Second declarative CRUD resource

Acceptance uses PHP 8.6 and MariaDB 12.3 exclusively in Docker, on branch `feature/arp-mvp-001a`
from updated main `7037199928cac5202041212935fcb31368a769be`. All three contract pins remain
`e096085177d59b02a997e8a9528dc784cd2af823`; an isolated checkout supplies that revision without
changing the adjacent contract repository.

`demo.customers` needs only logical, projection and publication declarations. Its explicit seed SQL
creates an InnoDB table with manual INTEGER primary key `id`, `name VARCHAR(100) NOT NULL` and three rows.
The server-owned resource registry independently enumerates physical bindings and per-resource operations,
readable and writable fields. Publication cannot authorize an unknown target. Client requests cannot choose
connections or physical locators. Seed ownership and database namespace checks remain enforced.

A real blocker required one limited core correction: `ReadResolver` previously rejected every contextual
STRING constraint. The CRUD profile now accepts `maximumLength` without a dictionary element, exports it,
and rejects values above observed physical capacity. Other contextual STRING constraints remain unsupported;
no controller, transport, reader, writer or business logic specific to customers was added.

Docker verification:

- `demo/crud-run check-resources`: 86 real HTTP/MariaDB requests, both authorized targets, independent metadata,
  LIST/GET/CREATE/UPDATE/DELETE on customers, 100/101 length boundaries, null/missing name rejection,
  same primary key in both resources, isolated writes/deletes and complete original seed preservation.
- `demo/crud-run check-minimal`: the same affected HTTP/MariaDB checks for the minimal application variant.
- Both runner modes repeat preparation without replacing existing seed rows; exercise eight rejected physical
  configurations, publication without permission, unauthorized identity and real discovery/rollback behavior.
- `tests/minimal-crud.php`: 27 directly affected cases plus length export, detached input, physical capacity
  rejection and continued rejection of unsupported contextual constraints.
- PHPCS: all seven affected PHP files passed. `git diff --check`: passed.

No unrelated contractual suites or browser tests were run. No automatic runtime DDL, generated identity,
new engine, menu or Angular change. Test containers and networks are stopped in `finally`.

### Evidencia en español

Ambos recursos aparecen en el catálogo autorizado con metadatos independientes. Customers utiliza solo logical,
projection y publication, con clave INTEGER manual y name STRING obligatorio de longitud máxima 100.
Las cinco operaciones se verifican por HTTP contra MariaDB real, incluidos el límite 100/101, identidades
coincidentes aisladas, repetición de la preparación y conservación completa de los 30 items y tres clientes semilla.
El registro del servidor autoriza tablas y permisos independientemente de las publicaciones; se rechazan conexiones,
localizadores y configuraciones ajenas. La única corrección del núcleo admite maximumLength lógico de STRING
sin diccionario y comprueba su capacidad física. No hay controlador de customers ni cambios Angular.

### ARP-MVP-001A regression fixture isolation correction

After `ec6c7c7`, the full CI regression suite exposed `CATALOG_INVALID` at `tests/discovery.php:107`.
The failure was reproduced in Docker: items-only observation providers were loading the evolving demo tree,
which now also declared customers. Earlier targeted MVP verification did not include this full suite.

Discovery, publications, generic API, demo isolation and MariaDB discovery now share the independent
`tests/fixtures/application-items` application. The MariaDB primary composition temporarily selects that
fixture and restores the original environment in `finally`. Its alternative-connection test again asserts
exactly one model, without filtering out unexpected models. No assertions were removed, exceptions hidden,
resolver behavior changed or demo files modified by this correction. No test consumers of either runnable
demo application tree remain.

Reproduced the failing quality job's commands using Docker PHP 8.6.0 and Composer 2.11.2 with the pinned
contract: `composer validate --no-check-publish`, `composer lint`, `composer test:core`, full `composer test`
and core report output all passed. PHPCS checked all 101 PHP files. The non-root run exercised all 28
rejection/atomicity cases, including mode-bit access denials. MariaDB 12.3 `tests/discovery-mariadb.php`
and `tests/demo-isolation.php` passed against a freshly prepared owned seed database; the containers and
network were removed afterward. `git diff --check` passed. No HTTP requests were repeated because this
correction changes only independent test fixtures and their consumers.