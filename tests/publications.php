<?php

declare(strict_types=1);

// Reuse the pinned contract harness, temporary application tree and deterministic observation provider.
require __DIR__ . '/discovery.php';

use Alxarafe\Arp\Dictionary\Configuration\{ApplicationCatalog,ConfigurationFailure,Publications};
use Alxarafe\Arp\Dictionary\{CatalogBuilder};
use Alxarafe\Arp\Dictionary\Cds\{ReadResolver,CrudHost,ListGetHost,RecordReader,RecordWriter};
use Alxarafe\Arp\Dictionary\Internal\{Parser,Projection};
use Arp\Tests\Contract;

Contract::same(
    file_get_contents(__DIR__ . '/../src/Configuration/schemas/publications.schema.json'),
    file_get_contents($contract->root . '/schemas/config/v1/publications.schema.json'),
    'Pinned publication schema'
);
$vectors = $contract->load('fixtures/metadata/v1/publications.json');
$examples = $contract->load('fixtures/metadata/v1/minimal-crud.json')->examples;
$bundle = (object)['physical' => (object)['items' => $contract->load(
    'fixtures/metadata/v1/observations/mariadb.yaml'
)], 'logical' => (object)['items' => $contract->load($examples->logical)],
    'projections' => (object)['public' => $contract->load($examples->public),
        'summary' => $contract->load($examples->summary)]];
$resolved = (new ReadResolver(true))->resolve($bundle, (new CatalogBuilder())->buildCatalog([])->catalog);
Contract::need($resolved->valid, 'Shared projections resolved');
Contract::need(count($vectors->cases) + count($vectors->rejectedSources) === 27, '27 shared publication cases');
foreach ($vectors->cases as $case) {
    $projections = $resolved->projection()->projections;
    if (isset($case->projectionOperations)) {
        foreach ($projections as $projection) {
            if ($projection->id === 'demo.items.crud') {
                $projection->operations = $case->projectionOperations;
            }
        }
    }
    try {
        $actual = ($case->document === null && !($case->present ?? false))
            ? [] : Publications::resolve($case->document, $projections);
        Contract::need(!isset($case->error), $case->id . ' expected rejection');
        Contract::same((object)$actual, $case->expected, $case->id);
    } catch (ConfigurationFailure $error) {
        $expected = ['schema' => 'CONFIGURATION_INVALID', 'projection unresolved' => 'PROJECTION_UNRESOLVED',
            'operation expansion' => 'OPERATION_EXPANSION'];
        Contract::same($error->reason, $expected[$case->error ?? ''] ?? null, $case->id);
    }
}
foreach ($vectors->rejectedSources as $path) {
    try {
        $contract->load($path);
        throw new RuntimeException('Duplicate YAML key accepted');
    } catch (\Alxarafe\Arp\Dictionary\Internal\Failure) {
        // Strict parser rejects duplicate keys before mapping.
    }
}
Contract::same(
    (object)Publications::resolve($contract->load($vectors->example), $resolved->projection()->projections),
    $vectors->exampleExpected,
    'Shared YAML example'
);
// Host-side expectations are independent of the pinned publication document schema.
$document = (object)['apiVersion' => 'arp.publications/v1', 'publications' => (object)[
    'demo.items' => (object)['projection' => 'demo.items.public', 'operations' => ['GET']],
]];
$views = [(object)['id' => 'demo.items.public', 'operations' => ['GET'], 'fields' => [
    (object)['name' => 'id'], (object)['name' => 'code'], (object)['name' => 'rating'],
]]];
$baseline = Publications::resolve($document, $views);
foreach ([['id', 'code', 'rating'], ['rating', 'id', 'code']] as $fields) {
    Contract::same(Publications::resolve($document, $views, ['demo.items' => $fields]), $baseline, 'Exact fields');
}
foreach (
    [
        ['demo.items' => ['id', 'code', 'unknown']],
        ['demo.items' => ['id', 'code']],
        ['demo.items' => ['id', 'code', 'rating', 'rating']],
        ['demo.items' => ['id', 'code', 'rating', 'unknown']],
        ['demo.items' => ['id', 'code', 1]],
        ['demo.items' => ['a' => 'id', 'b' => 'code', 'c' => 'rating']],
        ['demo.items' => null],
        ['demo.items' => []],
        ['demo.unknown' => ['id']],
    ] as $expectations
) {
    try {
        Publications::resolve($document, $views, $expectations);
        throw new RuntimeException('Invalid field expectation accepted');
    } catch (ConfigurationFailure $error) {
        Contract::same(
            $error->reason,
            isset($expectations['demo.unknown']) ? 'PUBLICATION_UNRESOLVED' : 'PUBLICATION_FIELDS_MISMATCH',
            'Field expectation rejection'
        );
    }
}
$document->publications->{'demo.items'}->operations = ['DELETE'];
try {
    Publications::resolve($document, $views, ['demo.items' => ['id', 'code', 'rating']]);
    throw new RuntimeException('Operation expansion accepted');
} catch (ConfigurationFailure $error) {
    Contract::same($error->reason, 'OPERATION_EXPANSION', 'Field expectations grant no operations');
}
echo "Publications: host-side field expectations passed.\n";
$base = sys_get_temp_dir() . '/arp-publications-' . bin2hex(random_bytes(8));
tree(__DIR__ . '/fixtures/application-items', $base);
try {
    $catalog = new ApplicationCatalog($base, $registry, true);
    $good = $catalog->load();
    $targets = $catalog->targets();
    $generation = $catalog->generation();
    foreach (
        ['', 'null', 'publications: {}',
        "apiVersion: arp.publications/v1\npublications:\n  demo.items: null",
        "apiVersion: arp.publications/v1\npublications:\n  demo.items: {}\n  demo.items: {}"] as $invalid
    ) {
        file_put_contents($base . '/config/publications.yaml', $invalid);
        try {
            $catalog->load();
            throw new RuntimeException('Invalid publication accepted');
        } catch (ConfigurationFailure) {
            Contract::need(
                $catalog->current() === $good && $catalog->generation() === $generation,
                'Atomic snapshot retained'
            );
            Contract::same($catalog->targets(), $targets, 'Atomic target registry retained');
        }
    }
    $reader = new class implements RecordReader {
        public function prepare($snapshot, $projection, $equalities): \Alxarafe\Arp\Dictionary\Cds\PreparedRead
        {
            throw new RuntimeException('Unauthorized reader reached');
        }
        public function open($plan, $current): \Alxarafe\Arp\Dictionary\Cds\ReadAttempt
        {
            throw new RuntimeException('Unauthorized reader reached');
        }
    };
    $writer = new class implements RecordWriter {
        public function transaction($snapshot, $projection, $equalities, $action, $current): mixed
        {
            throw new RuntimeException('Unauthorized writer reached');
        }
    };
    $allow = static fn() => ['allowed' => true, 'fields' => ['id','code','rating'],
        'equalities' => new stdClass()];
    $host = new CrudHost($catalog, $reader, $writer, $targets, $allow);
    $reads = new ListGetHost($catalog, $reader, $targets, $allow);
    $request = static fn($operation) => Projection::encode((object)['target' => 'demo.items',
        'operation' => $operation, 'inputs' => new stdClass()]);
    $context = ['identity' => 'local', 'policyRevision' => '1'];
    put($base . '/config/publications.yaml', (object)['apiVersion' => 'arp.publications/v1',
        'publications' => (object)['demo.items' => (object)['projection' => 'demo.items.public',
            'operations' => ['GET']]]]);
    $projectionPath = $base . '/metadata/modules/demo/projections/items-public.yaml';
    file_put_contents($projectionPath, str_replace(
        'operations: [LIST, GET, CREATE, UPDATE, DELETE]',
        'operations: [GET]',
        file_get_contents($projectionPath)
    ));
    $catalog->load();
    foreach (['CREATE','UPDATE','DELETE','LIST'] as $operation) {
        Contract::same(
            $host->invoke($request($operation), $context)['diagnostics'][0]['code'],
            $operation === 'LIST' ? 'CDS_LISTGET_UNAVAILABLE' : 'UNAVAILABLE',
            'Read-only publication'
        );
    }
    Contract::same(
        $reads->invoke($request('LIST'), $context)['diagnostics'][0]['code'],
        'CDS_LISTGET_UNAVAILABLE',
        'Standalone read restriction'
    );
    $denied = new CrudHost($catalog, $reader, $writer, $catalog->targets(), static fn() => ['allowed' => false]);
    Contract::same(
        $denied->invoke($request('GET'), $context)['diagnostics'][0]['code'],
        'CDS_LISTGET_UNAVAILABLE',
        'Publication grants no access'
    );
    unlink($base . '/config/publications.yaml');
    $catalog->load();
    Contract::same($catalog->targets(), [], 'Absent file publishes nothing');
    Contract::same(
        $host->invoke($request('GET'), $context)['diagnostics'][0]['code'],
        'CDS_LISTGET_UNAVAILABLE',
        'Discovery grants no access'
    );
} finally {
    erase($base);
}
echo "Publications: 27 shared cases, duplicate sources, atomic reload and host access restrictions passed.\n";
