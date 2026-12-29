<?php

declare(strict_types=1);

namespace Alxarafe\Arp\Dictionary\Configuration;

/** Resolves publication only: neither executor capabilities nor application policy are granted here. */
final class Publications
{
    /**
     * Optional trusted field expectations are keyed by public target identifier.
     * They assert exact field membership, not field-level authorization.
     */
    public static function resolve(mixed $document, array $projections, array $expectedFields = []): array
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
        foreach ($expectedFields as $id => $expected) {
            if (!isset($targets[$id])) {
                throw new ConfigurationFailure('PUBLICATION_UNRESOLVED');
            }
            if (!is_array($expected) || !array_is_list($expected)) {
                throw new ConfigurationFailure('PUBLICATION_FIELDS_MISMATCH');
            }
            foreach ($expected as $field) {
                if (!is_string($field)) {
                    throw new ConfigurationFailure('PUBLICATION_FIELDS_MISMATCH');
                }
            }
            $actual = $targets[$id]['fields'];
            sort($expected, SORT_STRING);
            sort($actual, SORT_STRING);
            if ($expected !== $actual) {
                throw new ConfigurationFailure('PUBLICATION_FIELDS_MISMATCH');
            }
        }
        return $targets;
    }
}
