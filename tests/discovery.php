<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/Support/Contract.php';

use Alxarafe\Arp\Dictionary\Configuration\{ApplicationCatalog,ConfigurationFailure,Connections};
use Alxarafe\Arp\Cds\Physical\PhysicalObservationProvider;
use Alxarafe\Arp\Dictionary\Internal\{Parser,Projection};
use Arp\Tests\Contract;

$contract = new Contract();
foreach (['databases','physical-bindings','metadata-discovery'] as $name) {
    Contract::need(file_get_contents(__DIR__ . '/../src/Configuration/schemas/' . $name . '.schema.json')
        === file_get_contents($contract->root . '/schemas/config/v1/' . $name . '.schema.json'), 'Pinned schema');
}
$defaultDatabases = $contract->load('examples/demo/config/databases.yaml');
$defaultBindings = $contract->load('examples/demo/config/physical-bindings.yaml');
$vectors = $contract->load('fixtures/config/v1/resolution.json');
Contract::need(count($vectors) === 11, 'Eleven shared vectors');
foreach ($vectors as $vector) {
    try {
        $connections = new Connections($vector->databases ?? $defaultDatabases, $vector->bindings ?? $defaultBindings);
        $actual = $connections->resolve($vector->physical);
        Contract::need(!isset($vector->error), $vector->id . ': expected error');
        Contract::same((object)$actual, $vector->expected, $vector->id);
        if (isset($vector->expectedSettingsRef)) {
            Contract::same($connections->settingsRef($actual['connection']), $vector->expectedSettingsRef, $vector->id);
        }
    } catch (ConfigurationFailure $error) {
        Contract::same($error->reason, $vector->error ?? null, $vector->id);
    }
}

function tree(string $from, string $to): void
{
    mkdir($to, 0777, true);
    foreach (scandir($from) as $entry) {
        if ($entry === '.' || $entry === '..') {
            continue;
        }
        if (is_dir($from . '/' . $entry)) {
            tree($from . '/' . $entry, $to . '/' . $entry);
        } else {
            copy($from . '/' . $entry, $to . '/' . $entry);
        }
    }
}
function erase(string $path): void
{
    if (is_dir($path) && !is_link($path)) {
        chmod($path, 0777);
        foreach (scandir($path) as $entry) {
            if ($entry !== '.' && $entry !== '..') {
                erase($path . '/' . $entry);
            }
        }
        rmdir($path);
    } else {
        unlink($path);
    }
}
function put(string $path, mixed $doc): void
{
    file_put_contents($path, Projection::encode($doc));
}
$observations = 0;
$failObservation = false;
$registry = ['primary' => ['driver' => 'mariadb', 'factory' => static function (
    $id,
    $target
) use (
    $contract,
    &$observations,
    &$failObservation
): PhysicalObservationProvider {
    return new class ($contract, $id, $target, $observations, $failObservation) implements PhysicalObservationProvider {
        public function __construct(
            private Contract $contract,
            private string $id,
            private array $target,
            private int &$count,
            private bool &$failObservation
        ) {
        }
        public function providerId(): string
        {
            return $this->target['connection'];
        }
        public function observe(): object
        {
            if ($this->failObservation) {
                throw new RuntimeException('private provider details');
            }
            ++$this->count;
            $doc = $this->contract->load('fixtures/metadata/v1/observations/mariadb.yaml');
            $doc->id = $this->id;
            return $doc;
        }
    };
}]];
$base = sys_get_temp_dir() . '/arp-discovery-' . bin2hex(random_bytes(8));
tree(__DIR__ . '/fixtures/application-items', $base);
try {
    $catalog = new ApplicationCatalog($base, $registry, true);
    $good = $catalog->load();
    Contract::need($good->valid && $observations === 1, 'Default metadata root and primary provider');
    Contract::need($catalog->resolve() === $good && $observations === 1, 'Accepted snapshot reused');
    Contract::need($catalog->publishRead($good, static fn() => 'ok') === 'ok', 'Read publication');
    $failObservation = true;
    try {
        $catalog->load();
        throw new RuntimeException('Provider error accepted');
    } catch (ConfigurationFailure $error) {
        Contract::need(
            $catalog->current() === $good && $error->getMessage() === 'CATALOG_INVALID',
            'Unexpected provider errors sanitized; accepted snapshot retained'
        );
    }
    $failObservation = false;
    put($base . '/config/metadata-discovery.yaml', (object)[
        'apiVersion' => 'arp.metadata-discovery/v1', 'roots' => ['metadata','metadata/modules','./metadata/']
    ]);
    Contract::need($catalog->load()->valid, 'Overlapping roots deduplicated');
    unlink($base . '/config/metadata-discovery.yaml');
    // IDs are typed: a dictionary element may share the logical model ID.
    put($base . '/metadata/extra.json', (object)['apiVersion' => 'arp.dictionary/v1',
        'elements' => [(object)['id' => 'demo.items', 'type' => 'STRING']]]);
    $path = $base . '/metadata/modules/demo/projections/items-public.yaml';
    rename($path, substr($path, 0, -5) . '.yml');
    Contract::need($catalog->load()->valid, 'JSON, YML, cross-module dictionary and typed identities');
    file_put_contents($base . '/metadata/ignored.YAML', 'invalid ignored extension');
    Contract::need($catalog->load()->valid, 'Only lowercase authoring extensions');

    $registry['external'] = $registry['primary'];
    put($base . '/config/databases.yaml', (object)['apiVersion' => 'arp.databases/v1',
        'databases' => (object)['alternative' => (object)['driver' => 'mariadb', 'settingsRef' => 'external']]]);
    put($base . '/config/physical-bindings.yaml', (object)['apiVersion' => 'arp.physical-bindings/v1',
        'bindings' => (object)['demo.items' => (object)['connection' => 'alternative']]]);
    Contract::need((new ApplicationCatalog($base, $registry, true))->load()->valid, 'Alternative registry provider');
} finally {
    erase($base);
}

$cases = [
    'duplicate logical' => static fn($b) => copy(
        $b . '/metadata/modules/demo/logical/items.yaml',
        $b . '/metadata/duplicate.yml'
    ),
    'duplicate projection' => static fn($b) => copy(
        $b . '/metadata/modules/demo/projections/items-public.yaml',
        $b . '/metadata/duplicate.yml'
    ),
    'duplicate dictionary' => static fn($b) => copy(
        $b . '/metadata/dictionary/demo.yaml',
        $b . '/metadata/duplicate.yaml'
    ),
    'unknown format' => static fn($b) => put($b . '/metadata/unknown.json', (object)['apiVersion' => 'unknown/v1']),
    'physical authoring' => static fn($b) => copy(
        $GLOBALS['contract']->root . '/fixtures/metadata/v1/observations/mariadb.yaml',
        $b . '/metadata/physical.yaml'
    ),
    'malformed source' => static fn($b) => file_put_contents($b . '/metadata/bad.yaml', 'x: [unterminated'),
    'invalid config' => static fn($b) => file_put_contents($b . '/config/physical-bindings.yaml', 'x: y'),
    'invalid discovery' => static fn($b) => file_put_contents($b . '/config/metadata-discovery.yaml', 'roots: []'),
    'missing mandatory config' => static fn($b) => unlink($b . '/config/databases.yaml'),
    'missing registry key' => static fn($b) => file_put_contents(
        $b . '/config/databases.yaml',
        "apiVersion: arp.databases/v1\ndatabases:\n  primary:\n    driver: mariadb\n    settingsRef: missing"
    ),
    'missing driver' => static fn($b) => file_put_contents(
        $b . '/config/databases.yaml',
        "apiVersion: arp.databases/v1\ndatabases:\n  primary:\n    driver: unavailable"
    ),
    'unused unknown connection' => static fn($b) => file_put_contents(
        $b . '/config/physical-bindings.yaml',
        "apiVersion: arp.physical-bindings/v1\nbindings:\n  other.items:\n    connection: missing"
    ),
    'dictionary reference' => static function ($b): void {
        $p = $b . '/metadata/modules/demo/logical/items.yaml';
        file_put_contents($p, str_replace('demo.itemCode', 'missing.element', file_get_contents($p)));
    },
    'missing reference' => static function ($b): void {
        $p = $b . '/metadata/modules/demo/projections/items-public.yaml';
        file_put_contents($p, str_replace('entity: demo.items', 'entity: missing.items', file_get_contents($p)));
    },
    'cycle' => static function ($b): void {
        $p = $b . '/metadata/modules/demo/projections/items-public.yaml';
        $text = str_replace('entity: demo.items', 'projection: demo.items.public', file_get_contents($p));
        file_put_contents($p, $text);
    },
    'missing root' => static fn($b) => file_put_contents(
        $b . '/config/metadata-discovery.yaml',
        "apiVersion: arp.metadata-discovery/v1\nroots: [missing]"
    ),
    'file root' => static fn($b) => file_put_contents(
        $b . '/config/metadata-discovery.yaml',
        "apiVersion: arp.metadata-discovery/v1\nroots: [config/databases.yaml]"
    ),
    'parent path' => static fn($b) => file_put_contents(
        $b . '/config/metadata-discovery.yaml',
        "apiVersion: arp.metadata-discovery/v1\nroots: [metadata/../metadata]"
    ),
    'absolute path' => static fn($b) => file_put_contents(
        $b . '/config/metadata-discovery.yaml',
        "apiVersion: arp.metadata-discovery/v1\nroots: [/metadata]"
    ),
    'broken ignored symlink' => static fn($b) => symlink('/missing', $b . '/metadata/ignored.txt'),
    'file symlink' => static fn($b) => symlink($b . '/config/databases.yaml', $b . '/metadata/link.yaml'),
    'directory symlink' => static fn($b) => symlink($b . '/config', $b . '/metadata/link'),
    'root component symlink' => static function ($b): void {
        symlink($b . '/metadata', $b . '/link');
        file_put_contents(
            $b . '/config/metadata-discovery.yaml',
            "apiVersion: arp.metadata-discovery/v1\nroots: [link/modules]"
        );
    },
    'optional config symlink' => static fn($b) => symlink('/missing', $b . '/config/physical-bindings.yaml'),
    'unreadable directory' => static function ($b): void {
        mkdir($b . '/metadata/denied');
        chmod($b . '/metadata/denied', 0000);
    },
    'unreadable source' => static fn($b) => chmod($b . '/metadata/dictionary/demo.yaml', 0000),
    'unreadable config' => static fn($b) => chmod($b . '/config/databases.yaml', 0000),
    'unreadable optional config' => static function ($b): void {
        file_put_contents($b . '/config/physical-bindings.yaml', '');
        chmod($b . '/config/physical-bindings.yaml', 0000);
    }
];
// Root bypasses mode bits. CI may run semantic tests as root; access evidence requires a non-root run.
$probe = tempnam(sys_get_temp_dir(), 'arp-access-');
chmod($probe, 0000);
clearstatcache(true, $probe);
$checksAccess = !is_readable($probe);
unlink($probe);
if (!$checksAccess) {
    foreach (array_keys($cases) as $label) {
        if (str_starts_with($label, 'unreadable ')) {
            unset($cases[$label]);
        }
    }
    echo "Access cases not executed: rerun as non-root to exercise mode-bit denials.\n";
}
foreach ($cases as $label => $mutate) {
    tree(__DIR__ . '/fixtures/application-items', $base);
    try {
        $catalog = new ApplicationCatalog($base, $registry, true);
        $previous = $catalog->load();
        $generation = $catalog->generation();
        $mutate($base);
        try {
            $catalog->load();
            throw new RuntimeException('Expected rejection: ' . $label);
        } catch (ConfigurationFailure) {
            Contract::need(
                $catalog->current() === $previous && $catalog->generation() === $generation,
                'Atomic rollback: ' . $label
            );
        }
        $fresh = new ApplicationCatalog($base, $registry, true);
        try {
            $fresh->resolve();
            throw new RuntimeException('Expected startup rejection: ' . $label);
        } catch (ConfigurationFailure) {
            Contract::need($fresh->current() === null, 'No partial startup: ' . $label);
        }
    } finally {
        erase($base);
    }
}
echo 'Discovery: 11 shared resolution fixtures, defaults, alternative, overlap, ' . count($cases)
    . " rejection/atomicity cases passed (run as non-root for access checks).\n";
