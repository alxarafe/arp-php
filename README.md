[Español](README_es.md)

# ARP-PHP

ARP-PHP is the PHP implementation of Alxarafe Resource Platform (ARP), a platform for building business applications
from declarative definitions of data, resources and operations. It helps developers reuse validation, metadata and
CRUD (create, read, update and delete) infrastructure instead of implementing it separately for every resource.

The library is independent of web frameworks and user interface technologies. It supports scalar dictionaries,
logical resource metadata, physical metadata generation from existing databases, declarative publication and a generic CRUD HTTP profile.
The MariaDB demonstration exposes two resources through the same API. Provider capabilities differ.

## Requirements and installation

PHP 8.5 or later and Composer are required for native use. Development targets PHP 8.5.
The core and MariaDB have been verified with PHP 8.5.14 and 8.6.1. Database drivers are required only for the
selected provider; Docker is optional. See [compatibility evidence](docs/conformance.md#php-runtime-support-policy).
The direct runtime dependency is `symfony/yaml` 8.2, not the Symfony framework.
For a source checkout, run `composer install` in its root. See the [integration application](https://github.com/alxarafe/arp-php-test)
for an example of Composer consumption.

## Try it with Docker

Docker, Python 3 and a clean independent checkout of [ARP-Contract](https://github.com/alxarafe/arp-contract)
at the revision in [write-contract.ref](write-contract.ref) are required. No host PHP installation is needed.
From the ARP-PHP checkout root, replace the example contract path with your actual pinned checkout:

```sh
export ARP_WRITE_CONTRACT_PATH=/absolute/path/to/pinned/arp-contract
python3 demo/crud-run check-resources
```

This runs real HTTP/MariaDB checks for `demo.items` and `demo.customers` and stops its isolated resources afterwards.
For interactive use, see the [CRUD demonstration instructions (Spanish)](demo/CRUD.md).

## Use the library

Validate a decimal using a declarative dictionary (after loading Composer autoload):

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
    return;
}
$catalog = $build->catalog;
$result = $catalog->validate('finance.amount', '1.2300');
// ['valid' => true, 'normalizedValue' => '1.23', 'issues' => []]
```

## Tests and documentation

- [Getting started](docs/public/en/getting-started/getting-started.md).
- [Documentation index](docs/README.md) and [public documentation](docs/public/README.md).
- [Contribution and test instructions](CONTRIBUTING.md), [changelog](CHANGELOG.md) and [acceptance evidence](docs/conformance.md).
- [AI entry point](llms.txt).

## Status and license

ARP-PHP is under development. The HTTP demonstration is local-only, not a production deployment or a claim of
complete ARP conformance. See the current implementation and pinned contracts for supported behavior.
Licensed under [Apache 2.0](LICENSE).
