# Declarative resource publication

Resource metadata describes logical entities and projections. Physical metadata describes observed database structures.
Publication selects which projections are exposed; trusted server configuration supplies connection bindings,
executors and authorization. These responsibilities are distinct.

The [minimal demonstration configuration](../../../../demo/application-minimal/) contains a logical entity
`demo.items`, a projection `demo.items.public` with fields `id`, `code`, `rating`, and a publication mapping:

```yaml
apiVersion: arp.publications/v1
publications:
  demo.items:
    projection: demo.items.public
  demo.customers:
    projection: demo.customers.public
```

The second resource uses the same infrastructure. See the actual [trusted target configuration](../../../../demo/crud-resources.php)
and [composition](../../../../demo/crud-composition.php). Discovery alone does not publish targets, and publication
never grants physical access or permissions. Do not accept client-supplied connection or table names.

The [read](../../../../listget-contract.ref) and [write](../../../../write-contract.ref) revisions identify the
applicable external contracts. Provider capabilities differ; consult [acceptance evidence](../../../conformance.md)
for the tested scope. The [HTTP guide](../api/crud-http.md) shows how to consume the local demonstration.

## PHP host field expectations

When composing publications from trusted application configuration, a PHP host can optionally assert the exact
field membership of selected public targets:

```php
$targets = \Alxarafe\Arp\Dictionary\Configuration\Publications::resolve(
    $publicationDocument,
    $resolvedProjections,
    ['demo.items' => ['id', 'code', 'rating']],
);
```

The third argument maps public target identifiers to lists of expected field names. Order is irrelevant;
missing, additional, duplicate or invalid field names fail with `PUBLICATION_FIELDS_MISMATCH`. Expectations for
unpublished targets fail with `PUBLICATION_UNRESOLVED`. Targets without expectations retain the existing behavior.
The returned fields retain projection order. This is a PHP host assertion, not an extension of the publication
schema, a field filter or an authorization policy. Supply projections from a valid resolved snapshot.

## Explicit observed catalog composition

Hosts that select their own metadata sources can use
`Alxarafe\Arp\Cds\Physical\PhysicalCatalog::fromSources($dictionary, $sources, $providers, $writeOperations)`.
The sources map contains `logical` and `projections` maps of trusted handles to `Source` objects.
Physical definitions come exclusively from the registered observation providers. The combined source and provider
count is limited to 256. The factory returns a `PhysicalCatalog` or an invalid `ReadResult` for intake failures.
No observation occurs during construction. Schema and semantic resolution occur when the catalog is resolved.
The existing constructor remains available for decoded definitions. `ReadResolver::prepareSources()` shares
raw source intake with `resolveSources()` and returns a decoded bundle or an invalid `ReadResult`.
Hosts retain responsibility for selecting sources and providers, and for handling intake failures.
