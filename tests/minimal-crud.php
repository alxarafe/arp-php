<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/Support/Contract.php';

use Alxarafe\Arp\Dictionary\CatalogBuilder;
use Alxarafe\Arp\Dictionary\Cds\ReadResolver;
use Arp\Tests\Contract;

$contract = new Contract();
foreach (['logical','projection'] as $name) {
    Contract::same(
        file_get_contents(__DIR__ . '/../src/Cds/schemas/' . $name . '.schema.json'),
        file_get_contents($contract->root . '/schemas/metadata/v1/' . $name . '.schema.json'),
        'Pinned schema'
    );
}
$vectors = $contract->load('fixtures/metadata/v1/minimal-crud.json');
Contract::need(count($vectors->cases) === 27, '27 shared cases');
$dictionary = (new CatalogBuilder())->buildCatalog([])->catalog;
$resolver = new ReadResolver(true);
$errors = ['schema' => 'SCHEMA_INVALID', 'operation expansion' => 'OPERATION_EXPANSION',
    'field expansion' => 'FIELD_NOT_EXPOSED', 'unrecognized column' => 'FIELD_NOT_EXPOSED',
    'physical reference' => 'REFERENCE_NOT_FOUND', 'missing column' => 'UNKNOWN_FIELD'];
foreach ($vectors->cases as $case) {
    $docs = new stdClass();
    foreach ($vectors->examples as $name => $path) {
        $docs->$name = $contract->load($path);
    }
    foreach ($case->set ?? [] as $name => $changes) {
        foreach ($changes as $key => $value) {
            $docs->$name->$key = $value;
        }
    }
    foreach ($case->omit ?? [] as $name => $keys) {
        foreach ($keys as $key) {
            unset($docs->$name->$key);
        }
    }
    $bundle = (object)['physical' => (object)['items' => $contract->load(
        'fixtures/metadata/v1/observations/mariadb.yaml'
    )], 'logical' => (object)['items' => $docs->logical],
        'projections' => (object)['public' => $docs->public, 'summary' => $docs->summary]];
    $before = serialize($bundle);
    $result = $resolver->resolve($bundle, $dictionary)->projection();
    Contract::same(serialize($bundle), $before, $case->id . ' detached');
    if (isset($case->error)) {
        Contract::need(!$result->valid, $case->id);
        Contract::same($result->issues[0]->code, 'CDS_READ_' . $errors[$case->error], $case->id);
        continue;
    }
    Contract::need($result->valid, $case->id);
    $projections = array_column($result->projections, null, 'id');
    foreach ($case->expected as $key => $expected) {
        $actual = match ($key) {
            'publicOperations' => $projections['demo.items.crud']->operations,
            'summaryOperations' => $projections['demo.items.summary']->operations,
            'logicalFields' => array_column($result->models[0]->fields, 'name'),
            'summaryFields' => array_column($projections['demo.items.summary']->fields, 'name')
        };
        if ($key === 'logicalFields') {
            // Compiled models retain their existing canonical ordering; projections retain declaration order.
            sort($actual);
            sort($expected);
        }
        Contract::same($actual, $expected, $case->id . ' ' . $key);
    }
    // New observed columns enrich the logical model, never the explicit public projection.
    $bundle->physical->items->columns[] = (object)['name' => 'private_added', 'nativeType' => 'varchar(10)',
        'scalarType' => 'STRING', 'nullable' => true];
    $expanded = $resolver->resolve($bundle, $dictionary)->projection();
    Contract::need($expanded->valid, $case->id . ' additional column');
    Contract::same($expanded->projections, $result->projections, $case->id . ' no automatic exposure');
}
// Dedicated minimal default bundle: candidate writes must still fail the read-only profile.
$bundle->logical->items = $contract->load($vectors->examples->logical);
$bundle->projections = (object)['public' => $contract->load($vectors->examples->public)];
Contract::same(
    (new ReadResolver())->resolve($bundle, $dictionary)->projection()->issues[0]->code,
    'CDS_READ_OPERATION_UNSUPPORTED',
    'Default operations do not enable writes in read-only profile'
);
echo "Minimal CRUD: 27 shared cases, schema parity, detached inputs, ordered fields, no automatic exposure passed.\n";

// Regression: a minimal string restriction needs no dictionary element.
$bundle->logical->items->fields = (object)['code' => (object)[
    'constraints' => (object)['maximumLength' => 12]
]];
$before = serialize($bundle);
$length = $resolver->resolve($bundle, $dictionary)->projection();
Contract::need($length->valid, 'Minimal STRING maximumLength accepted');
$code = array_column($length->models[0]->fields, null, 'name')['code'];
Contract::same($code->constraints->maximumLength, 12, 'Authored length exported');
Contract::same(serialize($bundle), $before, 'Length overlay leaves input detached');
$bundle->logical->items->fields->code->constraints->maximumLength = 13;
Contract::same(
    $resolver->resolve($bundle, $dictionary)->projection()->issues[0]->code,
    'CDS_READ_DOMAIN_NOT_REPRESENTABLE',
    'String length cannot exceed physical capacity'
);
$bundle->logical->items->fields->code->constraints = (object)['minimumLength' => 1];
Contract::same(
    $resolver->resolve($bundle, $dictionary)->projection()->issues[0]->code,
    'CDS_READ_PROFILE_UNSUPPORTED',
    'Other contextual string constraints remain outside the minimal fix'
);
echo "Minimal STRING length regression passed.\n";
