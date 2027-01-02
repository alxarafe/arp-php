# Quality and implementation evidence

These records describe specific implementation stages and tested revisions. They are not a fresh test run or a
blanket claim of conformance. Some records are in Spanish. Their original paths are retained for compatibility
with existing references, historical commands and machine-readable evidence consumers.

| Area | Records |
| --- | --- |
| Acceptance and API | [Acceptance evidence](../conformance.md) |
| CDS metadata | [Resolver](../cds-read-002.md), [physical observation](../cds-read-003.md), [closing audit](../cds-read-003-audit.md) |
| SQL | [Initial adapter](../sql-php-001.md), [four-engine read follow-up](../sql-php-002.md) |
| Oracle | [Experimental PDO qualification and limitations](oracle-pdo-native-qualification.md) |
| CRUD and seed | [CRUD](../crud-001b.md), [CRUD matrix](../crud-conformance.json), [seed](../seed-001.md) |
| Integer | [Implementation](../integer-002.md), [matrix](../integer-conformance.json) |
| Test coverage | [Inventory report](../test-001.md), [inventory](../test-001-inventory.json), [baseline](../test-001-conformance.json), [follow-up](../test-002.md), [follow-up matrix](../test-002-conformance.json) |
| Demonstration | [Validation](../../demo/VALIDATION.md) |

The matrix builder in [tests/build-test-matrix.php](../../tests/build-test-matrix.php) references existing JSON paths.
Do not relocate these artifacts without reviewing consumers and validating the resulting commands.
