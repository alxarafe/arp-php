<?php

declare(strict_types=1);

namespace Alxarafe\Arp\Dictionary\Configuration;

use Alxarafe\Arp\Dictionary\Internal\{Parser,Projection,Schema};
use Alxarafe\Arp\Cds\Physical\PhysicalObservationProvider;

/** Immutable configuration snapshot; factories and secrets belong exclusively to the application. */
final readonly class Connections
{
    private object $databases;
    private object $bindings;

    public function __construct(object $databases, object $bindings)
    {
        self::validate($databases, 'databases');
        self::validate($bindings, 'physical-bindings');
        $this->databases = Parser::parse(Projection::encode($databases->databases), 'json');
        $this->bindings = Parser::parse(Projection::encode($bindings->bindings), 'json');
        foreach ($this->bindings as $binding) {
            if (isset($binding->connection) && !isset($this->databases->{$binding->connection})) {
                throw new ConfigurationFailure('UNKNOWN_CONNECTION');
            }
        }
    }

    public static function validate(mixed $document, string $kind): void
    {
        $schema = Parser::parse(file_get_contents(__DIR__ . '/schemas/' . $kind . '.schema.json'), 'json');
        if (!Schema::accepts($document, $schema, $schema)) {
            throw new ConfigurationFailure('CONFIGURATION_INVALID');
        }
    }

    /** Separate components, never SQL. Missing defaults remain absent for the trusted adapter. */
    public function resolve(string $physical): array
    {
        $pattern = '/\A[A-Za-z][A-Za-z0-9_-]*(\.[A-Za-z][A-Za-z0-9_-]*)+\z/D';
        if (strlen($physical) > 128 || preg_match($pattern, $physical) !== 1) {
            throw new ConfigurationFailure('INVALID_PHYSICAL_ID');
        }
        $binding = $this->bindings->$physical ?? new \stdClass();
        $connection = $binding->connection ?? 'primary';
        $defaults = $this->databases->$connection ?? throw new ConfigurationFailure('UNKNOWN_CONNECTION');
        $parts = explode('.', $physical);
        $target = ['connection' => $connection, 'table' => $binding->table ?? end($parts)];
        foreach (['database','schema'] as $part) {
            if (isset($binding->$part) || isset($defaults->$part)) {
                $target[$part] = $binding->$part ?? $defaults->$part;
            }
        }
        return $target;
    }

    public function settingsRef(string $connection): string
    {
        $config = $this->databases->$connection ?? throw new ConfigurationFailure('UNKNOWN_CONNECTION');
        return $config->settingsRef ?? $connection;
    }

    /** Registry: settingsRef => ['driver' => string, 'factory' => Closure(string $id, array $target)].
     * Factories must apply every supplied component or fail; unspecified defaults belong to the provider.
     */
    public function validateRegistry(array $registry): void
    {
        foreach ($this->databases as $id => $config) {
            $entry = $registry[$this->settingsRef((string)$id)] ?? null;
            if (
                !is_array($entry) || ($entry['driver'] ?? null) !== $config->driver
                || !($entry['factory'] ?? null) instanceof \Closure
            ) {
                throw new ConfigurationFailure('REGISTRY_UNAVAILABLE');
            }
        }
    }

    public function provider(string $physical, array $registry): PhysicalObservationProvider
    {
        $target = $this->resolve($physical);
        $this->validateRegistry($registry);
        try {
            $provider = ($registry[$this->settingsRef($target['connection'])]['factory'])($physical, $target);
        } catch (\Throwable) {
            throw new ConfigurationFailure('PROVIDER_UNAVAILABLE');
        }
        if (!$provider instanceof PhysicalObservationProvider) {
            throw new ConfigurationFailure('PROVIDER_UNAVAILABLE');
        }
        return $provider;
    }
}
