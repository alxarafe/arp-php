<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/Support/Contract.php';
require __DIR__ . '/../demo/crud.php';

use Alxarafe\Arp\Dictionary\Configuration\{ApplicationCatalog,ConfigurationFailure};
use Alxarafe\Arp\Cds\Physical\MariaDbObservationProvider;
use Arp\Tests\Contract;

// Only the runner's owned, seeded database is used; this test performs no DDL or data writes.
$originalRoot = getenv('ARP_DEMO_APPLICATION_ROOT');
putenv('ARP_DEMO_APPLICATION_ROOT=' . __DIR__ . '/fixtures/application-items');
try {
    [$demo] = crudComposition();
    $primary = $demo->resolve();
    Contract::need($primary->valid, 'Real primary composition');
} finally {
    if ($originalRoot === false) {
        putenv('ARP_DEMO_APPLICATION_ROOT');
    } else {
        putenv('ARP_DEMO_APPLICATION_ROOT=' . $originalRoot);
    }
}
$base = sys_get_temp_dir() . '/arp-discovery-db-' . bin2hex(random_bytes(8));
mkdir($base . '/config', 0777, true);
mkdir($base . '/metadata', 0777, true);
$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(
    __DIR__ . '/fixtures/application-items/metadata',
    FilesystemIterator::SKIP_DOTS
));
foreach ($iterator as $file) {
    $relative = $iterator->getSubPathName();
    $to = $base . '/metadata/' . $relative;
    if (!is_dir(dirname($to))) {
        mkdir(dirname($to), 0777, true);
    }
    copy($file->getPathname(), $to);
}
try {
    $database = getenv('ARP_SEED_DATABASE');
    $connect = static fn() => new PDO(
        'mysql:host=' . getenv('ARP_DB_HOST') . ';dbname=' . $database . ';charset=utf8mb4',
        getenv('ARP_DB_USER'),
        getenv('ARP_DB_PASSWORD'),
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]
    );
    $registry = ['external' => ['driver' => 'mariadb', 'factory' => static function (
        $id,
        $target
    ) use (
        $connect,
        $database
    ): MariaDbObservationProvider {
        if (isset($target['schema']) && $target['schema'] !== ($target['database'] ?? $database)) {
            throw new RuntimeException('Conflicting MariaDB namespace');
        }
        return new MariaDbObservationProvider(
            $connect,
            $target['connection'],
            $id,
            $target['database'] ?? $database,
            $target['table'],
            2
        );
    }]];
    file_put_contents(
        $base . '/config/databases.yaml',
        "apiVersion: arp.databases/v1\ndatabases:\n  primary:\n    driver: mariadb\n    settingsRef: external\n"
        . "  alternative:\n    driver: mariadb\n    settingsRef: external\n    database: " . $database
    );
    file_put_contents(
        $base . '/config/physical-bindings.yaml',
        "apiVersion: arp.physical-bindings/v1\nbindings:\n  demo.items:\n    connection: alternative"
    );
    $catalog = new ApplicationCatalog($base, $registry, true);
    $valid = $catalog->load();
    Contract::need($valid->valid, 'Real alternative connection with explicit database');
    $models = $valid->projection()->models;
    Contract::need(
        count($models) === 1 && $models[0]->physical->source->provider === 'alternative',
        'Alternative provider actually observed'
    );
    $generation = $catalog->generation();
    file_put_contents(
        $base . '/config/physical-bindings.yaml',
        "apiVersion: arp.physical-bindings/v1\nbindings:\n  demo.items:\n    connection: alternative\n"
        . "    table: __arp_missing_resource"
    );
    try {
        $catalog->load();
        throw new RuntimeException('Missing resource accepted');
    } catch (ConfigurationFailure) {
        Contract::need(
            $catalog->current() === $valid && $catalog->generation() === $generation,
            'Observation failure preserves previous real catalog'
        );
    }
    file_put_contents(
        $base . '/config/physical-bindings.yaml',
        "apiVersion: arp.physical-bindings/v1\nbindings:\n  demo.items:\n    schema: incompatible"
    );
    try {
        $catalog->load();
        throw new RuntimeException('Contradictory namespace accepted');
    } catch (ConfigurationFailure) {
        Contract::need($catalog->current() === $valid, 'Factory failure preserves previous catalog');
    }
    echo "MariaDB discovery: primary, alternative, real introspection, missing resource and factory rollback passed.\n";
} finally {
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($iterator as $file) {
        if ($file->isDir()) {
            rmdir($file->getPathname());
        } else {
            unlink($file->getPathname());
        }
    }
    rmdir($base);
}
