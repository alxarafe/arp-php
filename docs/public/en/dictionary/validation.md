# Dictionary validation

A dictionary defines reusable scalar elements. The caller supplies immutable source snapshots through
`Alxarafe\Arp\Dictionary\Source`; `CatalogBuilder::buildCatalog()` validates them and returns a build result.
Check `isValid()` before using its catalog. The library does not discover files implicitly.

See the [minimal PHP example](../../../../README.md#use-the-library) for source construction and decimal validation.
`Catalog::ids()` lists elements, `resolve()` describes an element, `validate()` checks a portable value, and
`descriptorJson()` returns exact descriptor JSON. Keep INTEGER and DECIMAL values as strings rather than floats.
Do not coerce rejected input into a different type. Inspect validation issues when `valid` is false.

The [dictionary contract revision](../../../../contract.ref) identifies the external normative source in
[ARP-Contract](https://github.com/alxarafe/arp-contract). The [dictionary HTTP demo](../../../../demo/README.md)
is a separate local adapter, not a normative transport contract.
