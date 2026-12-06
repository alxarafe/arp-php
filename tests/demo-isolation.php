<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/Support/Contract.php';
require __DIR__ . '/../demo/crud.php';

use Alxarafe\Arp\Dictionary\Configuration\ConfigurationFailure;
use Arp\Tests\Contract;

// Run only with the isolated demo runner's owned seed database. No DDL or data writes.
$base = sys_get_temp_dir() . '/arp-demo-isolation-' . bin2hex(random_bytes(8));
mkdir($base . '/config', 0777, true);
mkdir($base . '/metadata', 0777, true);
$originalRoot = getenv('ARP_DEMO_APPLICATION_ROOT');
$database = getenv('ARP_SEED_DATABASE');
$defaultConfig = "apiVersion: arp.databases/v1\ndatabases:\n  primary:\n    driver: mariadb\n";
$bindings = "apiVersion: arp.physical-bindings/v1\nbindings:\n  demo.items:\n";
$logicalPath = $base . '/metadata/items.yaml';
$logical = file_get_contents(__DIR__ . '/fixtures/application-items/metadata/modules/demo/logical/items.yaml');
$cases = [
    'connection database' => [$defaultConfig . '    database: arp_seed_outside', null],
    'binding database' => [$defaultConfig, $bindings . '    database: arp_seed_outside'],
    'binding schema' => [$defaultConfig, $bindings . '    schema: arp_seed_outside'],
    'consistent foreign namespace' => [$defaultConfig . '    database: arp_seed_outside',
        $bindings . '    schema: arp_seed_outside'],
    'registered table for wrong resource' => [$defaultConfig, $bindings . '    table: customers'],
    'other table in owned database' => [$defaultConfig, $bindings . '    table: __arp_seed_owner'],
    'other connection alias' => [$defaultConfig
        . "  alternative:\n    driver: mariadb\n    settingsRef: primary", $bindings . '    connection: alternative'],
    'other abstract resource' => [$defaultConfig, null]
];
try {
    putenv('ARP_DEMO_APPLICATION_ROOT=' . $base);
    file_put_contents($logicalPath, $logical);
    copy(__DIR__ . '/fixtures/application-items/metadata/dictionary/demo.yaml', $base . '/metadata/dictionary.yaml');
    file_put_contents(
        $base . '/config/databases.yaml',
        $defaultConfig . '    database: ' . $database . "\n    schema: " . $database
    );
    file_put_contents($base . '/config/physical-bindings.yaml', $bindings . '    table: items');
    copy(
        __DIR__ . '/fixtures/application-items/metadata/modules/demo/projections/items-public.yaml',
        $base . '/metadata/projection.yaml'
    );
    file_put_contents(
        $base . '/config/publications.yaml',
        "apiVersion: arp.publications/v1\npublications:\n  demo.items:\n    projection: demo.items.public"
    );
    [$catalog] = crudComposition();
    Contract::need($catalog->resolve()->valid, 'Explicit owned resource remains accepted');
    file_put_contents(
        $base . '/config/publications.yaml',
        "\n  demo.unregistered:\n    projection: demo.items.public",
        FILE_APPEND
    );
    [, , $profile] = crudComposition();
    $context = ['identity' => 'demo-local', 'policyRevision' => 'isolation-test'];
    $authorized = $profile->targets($context)['targets'];
    Contract::need(
        count($authorized) === 1 && $authorized[0]['target'] === 'demo.items',
        'Publication does not authorize an unregistered target'
    );
    Contract::need(
        $profile->metadata('demo.unregistered', $context) === null,
        'Unregistered publication has no authorized metadata'
    );
    Contract::need(
        $profile->targets(['identity' => 'other', 'policyRevision' => 'isolation-test'])['targets'] === [],
        'Server identity permissions remain independent of publication'
    );
    foreach ($cases as $label => [$config, $binding]) {
        file_put_contents($base . '/config/databases.yaml', $config);
        if ($binding === null) {
            if (file_exists($base . '/config/physical-bindings.yaml')) {
                unlink($base . '/config/physical-bindings.yaml');
            }
        } else {
            file_put_contents($base . '/config/physical-bindings.yaml', $binding);
        }
        file_put_contents($logicalPath, $label === 'other abstract resource'
            ? str_replace('physical: demo.items', 'physical: other.items', $logical) : $logical);
        $candidate = null;
        try {
            [$candidate] = crudComposition();
            $candidate->resolve();
            throw new RuntimeException('Unsafe demo configuration accepted: ' . $label);
        } catch (ConfigurationFailure $error) {
            // Factory rejection precedes observe()/SQL on the selected resource; observation errors differ.
            Contract::need($error->reason === 'PROVIDER_UNAVAILABLE', 'Rejected before observation: ' . $label);
            Contract::need($candidate === null || $candidate->current() === null, 'No unsafe catalog accepted: ' . $label);
        }
    }
    echo "PASS demo isolation: owned resource accepted; 8 incompatible configurations rejected before observation.\n";
} finally {
    if ($originalRoot === false) {
        putenv('ARP_DEMO_APPLICATION_ROOT');
    } else {
        putenv('ARP_DEMO_APPLICATION_ROOT=' . $originalRoot);
    }
    foreach (glob($base . '/config/*') as $file) {
        unlink($file);
    }
    unlink($base . '/metadata/projection.yaml');
    unlink($logicalPath);
    unlink($base . '/metadata/dictionary.yaml');
    rmdir($base . '/metadata');
    rmdir($base . '/config');
    rmdir($base);
}
