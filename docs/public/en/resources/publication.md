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
