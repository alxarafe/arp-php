# Oracle PDO native qualification — experimental baseline

Date: 2027-01-02. Record: ARP-B0-ORACLE-002. Status: native minimum CRUD PASS;
LONG retrieval limitation confirmed. This is not ARP provider conformance or a production support declaration.

## Tested environment

- Oracle AI Database 26ai Free 23.26.4.0.0, PDB FREEPDB1, AL32UTF8 session.
- Server image: `container-registry.oracle.com/database/free@sha256:f5a1791bf5628fd1a97e07584ff5ac5537da5021c23e70f5083f48c8fcd6476e`.
- PHP 8.5.14 NTS, Debian 12 x86-64, PDO_OCI 1.2.0, Instant Client 23.26.4 package selection.
- PHP image ID: `sha256:23488621834f8563846ea6f9f23e4f9aee559f1b413e09378241396ec99cb109`.
- Rust fixture source: arp-rust `2609d28`; PHP probes reuse its schema and catalog queries.
- Isolated Docker network, no published ports, restricted schema principal with CREATE SESSION only.
  Administrative fixture setup is separate from application operations.

## Observed results

| Area | Result | Boundary |
| --- | --- | --- |
| Driver loading, authentication, schema, PDB | PASS | Tested local images only |
| Prepared Unicode parameters | PASS | Tested nonempty strings |
| NUMBER(38), exact decimal, negative scale, signed 64-bit endpoints | PASS | Raw strings; no float conversion |
| NULL and empty string | PASS | Oracle maps empty character string to NULL; not portable empty-string preservation |
| Native metadata | PASS for fixture | 15 groups, 119 records, two equal observations, independent Python validation |
| LONG | FAIL for two non-null fixtures | See limitation below |
| Native minimum CRUD | PASS | NUMBER(19,0) primary key, VARCHAR2(40 CHAR) NOT NULL; not ARP CRUD |
| Duplicate key, NULL, 41 ASCII characters | PASS | Expected rejection |
| Update, no-op update, missing update/delete | PASS | Matched no-op update reports one affected row |
| Rollback, isolation, commit visibility | PASS | Two connections; no exhaustive isolation-level qualification |
| Unauthorized CREATE TABLE | PASS | Expected rejection; authorized DDL not tested |
| Docker cleanup | PASS reported | Owned container and network removed |

NUMBER(19,0) can represent values outside signed 64-bit range. The endpoint tests do not establish
that this physical type alone enforces the ARP integer domain. Oracle character length and empty-string
semantics require explicit mapping and validation; no universal Unicode length equivalence is asserted.

## Implantation limitation: ARP-LIM-ORACLE-PDO-001

**Confirmed, unresolved.** Scope: PDO_OCI 1.2.0 on the tested PHP/Oracle profile, LONG retrieval.

| Fixture | Expected bytes | Returned bytes | Exact | UTF-8 |
| --- | ---: | ---: | --- | --- |
| ASCII | 32003 | 512 | No | Valid |
| NULL | — | — | Yes | Not applicable |
| Multibyte | 31500 | 512 | No | Invalid |

Ordinary fetch and bound-column fetch with an explicit 65536-byte size, using PARAM_STR and PARAM_LOB,
all failed for both non-null fixtures. The driver emitted a truncation warning. No general limit on
VARCHAR2 or CLOB is established by these tests. Oracle native LONG capability is distinct from PDO access.

Required future provider behavior: recognize native LONG, reject truncated results, preserve known facts,
mark affected observations incomplete and expose the restriction to implantators. Do not silently shorten
existing data or publish incomplete expressions as complete. Avoid generating LONG for new structures.
This policy is proposed, not implemented. OCI8 and alternative lossless retrieval are deferred; neither is
qualified here. CLOB is a candidate for new large text fields, not a qualified substitute in this record.
The limitation does not block the tested native minimum CRUD; advanced legacy discovery can be affected.

## Error and transaction observations

| SQLSTATE | Oracle code | Observed condition |
| --- | ---: | --- |
| HY000 | 1 | Unique constraint violation |
| HY000 | 1400 | NOT NULL violation |
| HY000 | 12899 | Column length exceeded |
| HY000 | 1031 | Insufficient privileges |

Future classification must consider native codes and operation context, not SQLSTATE or message text alone.
Do not infer transaction certainty from these four errors. Oracle implicit DDL commits, authorized create-only
planning/execution, collision recovery, deadlocks, uncertain commit/rollback, cross-schema visibility,
full native type coverage and ARP bidirectional metadata/CRUD remain unqualified.

## Evidence provenance and reproducibility

Operator-reported runs under `.arp-evidence/B0/oracle-php/` (local evidence, not repository paths):

| Run directory | Outcome |
| --- | --- |
| `build` | Driver validation PASS |
| `connectivity-20270102-110525` | PASS |
| `discovery-20270102-110843` | Exit 1, two LONG failures |
| `long-diagnostic-20270102-111109` | Exit 1, same two failures, measured lengths and UTF-8 |
| `crud-20270102-111845` | Exit 0, zero mandatory failures; LONG alternatives failed |

Both discovery exports reported SHA-256 `bb14ef3abae7f989022bb43b268088863eaee055bdc32ea1bfed0d7b017178a5`.
The original probe archives have SHA-256:

- CD: `585f7a537e47e20965634e6d3e1b751b4659cb0379d802acc3a7101a7a96b7dd`.
- EF: `d9c856af92e0ffcd30d893480ffc05e9615f427973b5608fb7731c200258a4d4`.
- Rust source archive: `3b77efcd64e726fd6cf74fff3da791e4a4114e4056e4e1654fae96157c9514bb`.

The report is based on inspected probe sources and operator-supplied execution output. Raw local logs and JSON
must be retained separately; their full contents have not been independently inspected by the report author.
Do not publish credentials or unreviewed raw logs. No new test execution is claimed by this record.

## Disposition

Keep Oracle in the PHP-first five-engine MVP. Prefer PDO_OCI provisionally; do not require OCI8 at this stage.
Record effective restrictions separately from native engine capabilities and expose them in public documentation
and future capability reporting. No Oracle ARP adapter, normative contract change or full P0 qualification is
claimed. Proceed to the five-engine P0 baseline matrix.
