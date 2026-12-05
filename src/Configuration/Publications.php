<?php

declare(strict_types=1);

namespace Alxarafe\Arp\Dictionary\Configuration;

/** Resolves publication only: neither executor capabilities nor application policy are granted here. */
final class Publications
{
    public static function resolve(mixed $document, array $projections): array
    {
        Connections::validate($document, 'publications');
        $indexed = array_column($projections, null, 'id');
        $targets = [];
        foreach ($document->publications as $id => $entry) {
            $reference = $entry->projection ?? $id;
            $projection = $indexed[$reference] ?? throw new ConfigurationFailure('PROJECTION_UNRESOLVED');
            $operations = $entry->operations ?? $projection->operations;
            if (array_diff($operations, $projection->operations)) {
                throw new ConfigurationFailure('OPERATION_EXPANSION');
            }
            $targets[$id] = ['projection' => $reference, 'operations' => $operations,
                'fields' => array_column($projection->fields, 'name')];
        }
        return $targets;
    }
}
