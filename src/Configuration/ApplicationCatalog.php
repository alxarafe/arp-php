<?php

declare(strict_types=1);

namespace Alxarafe\Arp\Dictionary\Configuration;

use Alxarafe\Arp\Dictionary\{CatalogBuilder,Source};
use Alxarafe\Arp\Dictionary\Internal\{Parser,Schema};
use Alxarafe\Arp\Dictionary\Cds\{ReadCatalog,ReadPublication,ReadResolver,ReadResult};
use Alxarafe\Arp\Cds\Physical\PhysicalCatalog;

/** Explicit startup/load only. The host serializes loads and freezes the application tree during each load. */
final class ApplicationCatalog implements ReadCatalog
{
    private ReadPublication $publication;

    public function __construct(
        private readonly string $applicationRoot,
        private readonly array $registry,
        private readonly bool $writeOperations = false
    ) {
        $this->publication = new ReadPublication();
    }

    private function document(Source $source): mixed
    {
        $parsed = (new ReadResolver())->parse($source);
        if (!$parsed['valid']) {
            throw new ConfigurationFailure('SOURCE_INVALID');
        }
        return $parsed['document'];
    }

    /** A failure throws without invalidating the previously accepted generation. */
    public function load(): ReadResult
    {
        $files = new ApplicationFiles($this->applicationRoot);
        $databases = $this->document($files->config('databases'));
        $bindingSource = $files->config('physical-bindings', true);
        $bindings = $bindingSource === null
            ? (object)['apiVersion' => 'arp.physical-bindings/v1', 'bindings' => new \stdClass()]
            : $this->document($bindingSource);
        if (!$databases instanceof \stdClass || !$bindings instanceof \stdClass) {
            throw new ConfigurationFailure('CONFIGURATION_INVALID');
        }
        $connections = new Connections($databases, $bindings);
        $connections->validateRegistry($this->registry);
        $discoverySource = $files->config('metadata-discovery', true);
        $discovery = $discoverySource === null
            ? (object)['apiVersion' => 'arp.metadata-discovery/v1', 'roots' => ['metadata']]
            : $this->document($discoverySource);
        Connections::validate($discovery, 'metadata-discovery');
        $dictionarySources = [];
        $definitions = (object)['logical' => new \stdClass(), 'projections' => new \stdClass()];
        $physicalIds = [];
        foreach ($files->discover($discovery->roots) as $source) {
            $doc = $this->document($source);
            $version = $doc instanceof \stdClass ? ($doc->apiVersion ?? null) : null;
            if ($version === 'arp.dictionary/v1') {
                $dictionarySources[] = $source;
                continue;
            }
            $kind = match ($version) {
                'arp.logical/v1' => 'logical', 'arp.projection/v1' => 'projections',
                default => throw new ConfigurationFailure('AUTHORING_FORMAT_INVALID')
            };
            $schemaName = $kind === 'logical' ? 'logical' : 'projection';
            $schemaPath = __DIR__ . '/../Cds/schemas/' . $schemaName . '.schema.json';
            $schema = Parser::parse(file_get_contents($schemaPath), 'json');
            if (!Schema::accepts($doc, $schema, $schema)) {
                throw new ConfigurationFailure('AUTHORING_SCHEMA_INVALID');
            }
            if (isset($definitions->$kind->{$doc->id})) {
                throw new ConfigurationFailure('DUPLICATE_ID');
            }
            $definitions->$kind->{$doc->id} = $doc;
            if ($kind === 'logical') {
                $physicalIds[ReadResolver::physicalId($doc)] = true;
            }
        }
        $dictionary = (new CatalogBuilder())->buildCatalog($dictionarySources);
        if (!$dictionary->isValid()) {
            throw new ConfigurationFailure('DICTIONARY_INVALID');
        }
        $providers = [];
        foreach (array_keys($physicalIds) as $id) {
            $providers[$id] = $connections->provider($id, $this->registry);
        }
        try {
            $candidate = new PhysicalCatalog($dictionary->catalog, $definitions, $providers, $this->writeOperations);
            $result = $candidate->resolve();
        } catch (\Throwable) {
            throw new ConfigurationFailure('CATALOG_INVALID');
        }
        if (!$result->valid) {
            throw new ConfigurationFailure('CATALOG_INVALID');
        }
        return $this->publication->publish($this->publication->beginGeneration(), $result);
    }

    public function resolve(): ReadResult
    {
        return $this->current() ?? $this->load();
    }

    public function current(): ?ReadResult
    {
        return $this->publication->current();
    }

    public function generation(): int
    {
        return $this->publication->generation();
    }

    public function publishRead(ReadResult $expected, \Closure $publish): mixed
    {
        return $this->publication->publishRead($expected, $publish);
    }
}
