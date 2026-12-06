<?php

declare(strict_types=1);

use Alxarafe\Arp\Cds\Physical\MariaDbObservationProvider;
use Alxarafe\Arp\Dictionary\Configuration\ApplicationCatalog;
use Alxarafe\Arp\Dictionary\Cds\CrudHost;
use Alxarafe\Arp\MariaDb\{MariaDbRecordReader,MariaDbRecordWriter};

/** Server-owned composition; no client supplied connection, identifier or file path is used here. */
function crudComposition(): array
{
    $database = getenv('ARP_SEED_DATABASE') ?: '';
    if (preg_match('/\Aarp_seed_[A-Za-z0-9_]{1,54}\z/D', $database) !== 1) {
        throw new RuntimeException('A dedicated seed database is required');
    }
    $host = getenv('ARP_DB_HOST') ?: '127.0.0.1';
    $port = getenv('ARP_DB_PORT') ?: '3306';
    $user = getenv('ARP_DB_USER') ?: 'root';
    $password = getenv('ARP_DB_PASSWORD') ?: '';
    $connect = static fn(): PDO => new PDO(
        "mysql:host={$host};port={$port};dbname={$database};charset=utf8mb4",
        $user,
        $password,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_STRINGIFY_FETCHES => true, PDO::ATTR_PERSISTENT => false]
    );
    $pdo = $connect();
    if ($pdo->query('SELECT token FROM __arp_seed_owner LIMIT 1')->fetchColumn() !== 'arp.seed.demo/1') {
        throw new RuntimeException('Not a demo seed database');
    }
    $resources = require __DIR__ . '/crud-resources.php';
    $applicationRoot = getenv('ARP_DEMO_APPLICATION_ROOT') ?: __DIR__ . '/application';
    $catalog = new ApplicationCatalog($applicationRoot, [
        'primary' => ['driver' => 'mariadb', 'factory' => static function (
            string $id,
            array $target
        ) use (
            $connect,
            $database,
            $resources
        ): MariaDbObservationProvider {
            // Physical bindings must match the independent server-owned registry exactly.
            $resource = $resources[$id] ?? null;
            if (
                $resource === null || $target['connection'] !== $resource['connection']
                || $target['table'] !== $resource['table']
                || (isset($target['database']) && $target['database'] !== $database)
                || (isset($target['schema']) && $target['schema'] !== $database)
            ) {
                throw new RuntimeException('Binding outside the owned demo resource');
            }
            return new MariaDbObservationProvider(
                $connect,
                $target['connection'],
                $id,
                $database,
                $target['table'],
                2
            );
        }]
    ], true);
    $targets = $catalog->targets();
    $authorizer = static function ($target, $operation, $context) use ($resources): array {
        $permission = $resources[$target] ?? null;
        return [
            'allowed' => $permission !== null && ($context['identity'] ?? '') === 'demo-local'
                && in_array($operation, $permission['operations'], true),
            'fields' => $permission['fields'] ?? [],
            'writableFields' => $permission['writableFields'] ?? [],
            'equalities' => new stdClass()
        ];
    };
    $reader = new MariaDbRecordReader($connect, 2);
    $writer = new MariaDbRecordWriter($connect, 2);
    $host = new CrudHost($catalog, $reader, $writer, $targets, $authorizer);
    $profile = new \Alxarafe\Arp\Dictionary\Cds\CrudApiProfile(
        $catalog,
        $targets,
        $authorizer,
        static function ($snapshot, $registration, $operation, $access) use ($reader, $writer, $catalog): bool {
            $prepared = $reader->prepare($snapshot, $registration['projection'], $access['equalities']);
            if (count($prepared->keys) > 7 || PHP_INT_SIZE !== 8) {
                return false;
            }
            $attempt = $reader->open(
                new \Alxarafe\Arp\Dictionary\Cds\ReadPlan($prepared, null, false, 1),
                static fn(): bool => $catalog->current() === $snapshot
            );
            try {
                $attempt->complete();
            } finally {
                $attempt->close();
            }
            if (!in_array($operation, ['LIST','GET'], true)) {
                // The provider checks engine, effects, columns and transaction support without executing DML.
                $writer->transaction(
                    $snapshot,
                    $registration['projection'],
                    $access['equalities'],
                    static fn($transaction): bool => true,
                    static function (): void {
                    }
                );
            }
            return true;
        }
    );
    return [$catalog, $host, $profile];
}
