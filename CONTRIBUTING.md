# Contributing to ARP-PHP

Read [AGENTS.md](AGENTS.md), the [architecture](docs/architecture/README.md) and the
[documentation index](docs/README.md) before changing the implementation.

## Development workflow

Work on a focused branch from the intended integration branch. Keep changes scoped, preserve existing contract
semantics and add targeted regression tests for behavior changes. Review the diff and run `git diff --check`.
Follow `.editorconfig` and the existing PSR-12 configuration. Do not change contract pins merely to make tests pass.
Contract changes belong in ARP-Contract and must be reviewed independently.

## Local verification

Use PHP 8.5, Composer and the extensions required by the selected checks, or an isolated Docker environment.
The [CI workflow](.github/workflows/ci.yml) defines the PHP toolchain and mandatory generic and MariaDB checks.
From the repository root, install dependencies and prepare independent contract checkouts:

```sh
composer install --no-interaction
contract_dir="$(mktemp -d)/arp-contract"
write_dir="${contract_dir}-write"
git clone https://github.com/alxarafe/arp-contract.git "$contract_dir"
git -C "$contract_dir" checkout --detach "$(cat contract.ref)"
git -C "$contract_dir" worktree add --detach "$write_dir" "$(cat write-contract.ref)"
export ARP_CONTRACT_PATH="$contract_dir"
export ARP_WRITE_CONTRACT_PATH="$write_dir"
composer lint
composer test
```

The generic suite is not evidence of real database execution. Use the provider checks and CI service configuration
for SQL-specific verification; never point database tests at production or shared application data.
For structural contract checks, install the pinned contract's `tools/requirements.txt` in an isolated Python
virtual environment and run `composer test:structure` with that environment active.
Consult `listget-contract.ref` and the relevant provider instructions for read-specific checks.

For local provider runners, build the test image explicitly from the repository root:

```sh
docker build -t arp-php-test:php85-local \\
    -f providers/mariadb/docker/Dockerfile providers/mariadb/docker
docker build -t arp-php-test:php86-local \\
    --build-arg PHP_IMAGE=php:8.6-cli-bookworm@sha256:3afec3b5a1050347a82a9eeaafe48c707a1e877c4413f6d2867120e58b209df8 \\
    -f providers/mariadb/docker/Dockerfile providers/mariadb/docker
```

The three provider runners default to `arp-php-test:php85-local` and verify PHP 8.5.
For PHP 8.6 pass `--php-image arp-php-test:php86-local --php-version 8.6.1`.
For exact PHP 8.5 qualification pass `--php-version 8.5.14`.
Each runner records the actual version and immutable local image ID and uses that ID for execution.
Core and MariaDB checks are the mandatory compatibility baseline. Other SQL providers are optional and qualified
separately. Their native drivers are not required for the generic suite or MariaDB. The additional SQL image
(`providers/integration/Dockerfile`) accepts `PHP_TEST_IMAGE`; its PHP 8.6 build is currently blocked by the
absence of PECL. SQL Server driver compilation on PHP 8.6 has not been verified.

For the local HTTP/MariaDB demonstration, follow [getting started](docs/public/en/getting-started/getting-started.md).
The [HTTP CI workflow](.github/workflows/crud-http.yml) runs a separate real HTTP regression.

## Documentation and review

Keep the English and Spanish README equivalent and maintain Spanish essentials. Advanced documentation may remain
English-only. Update public guides, architecture and the Unreleased changelog when applicable. Preserve historical
records and machine-consumed evidence paths. Verify relative links and reproduce changed examples from an independent
checkout before publication. Report the exact checks run, their results and any checks not run in the pull request.
Do not claim a release, full conformance or a successful check without evidence.
