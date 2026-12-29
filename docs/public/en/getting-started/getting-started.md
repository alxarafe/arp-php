# Getting started

[Español](../../es/getting-started/getting-started.md)

ARP-PHP provides reusable dictionary validation, resource metadata and CRUD infrastructure for business applications.
It is a library, not a complete ERP or a web framework.

## Install from source

Use PHP 8.5 or later and Composer. Database drivers are needed only for the selected provider. From the repository root:

```sh
composer install
```

Run the [minimal dictionary example](../../../../README.md#use-the-library) after loading `vendor/autoload.php`.
The example validates an exact decimal string without a database.

## Try two resources with Docker

Install Docker and Python 3. From the ARP-PHP root, create a separate contract checkout at the pinned revision:

```sh
contract_dir="$(mktemp -d)/arp-contract"
git clone https://github.com/alxarafe/arp-contract.git "$contract_dir"
git -C "$contract_dir" checkout --detach "$(cat write-contract.ref)"
export ARP_WRITE_CONTRACT_PATH="$contract_dir"
python3 demo/crud-run check-resources
```

The check creates isolated HTTP and MariaDB containers, exercises `demo.items` and `demo.customers`, and stops
its resources afterwards. No host PHP is needed. The checkout remains available for subsequent runs.

For interactive use, run `python3 demo/crud-run start` and later `python3 demo/crud-run stop` from the same root.
The HTTP service binds to loopback only. See the [HTTP guide](../api/crud-http.md) for credentials and requests.
Do not use the demonstration as a production service.

Next: [dictionary validation](../dictionary/validation.md) and [resource publication](../resources/publication.md).
