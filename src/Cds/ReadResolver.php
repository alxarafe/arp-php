<?php

declare(strict_types=1);

namespace Alxarafe\Arp\Dictionary\Cds;

use Alxarafe\Arp\Dictionary\{Catalog,Source};
use Alxarafe\Arp\Dictionary\Internal\{Parser,Number,Projection,Failure,Integer,Schema};

/** Pure, bounded CDS metadata compiler. The dictionary must already be validated. */
final class ReadResolver
{
    private const KINDS = ['physical','logical','projections'];
    private array $schemas;

    public function __construct(private readonly bool $writeOperations = false)
    {
        $this->schemas = [];
        foreach (['physical','logical','projection'] as $i => $name) {
            $this->schemas[self::KINDS[$i]] = json_decode(
                file_get_contents(__DIR__ . '/schemas/' . $name . '.schema.json'),
                false,
                512,
                JSON_THROW_ON_ERROR
            );
        }
    }

    /** Shared physical reference default; callers validate the authoring schema first. */
    public static function physicalId(object $logical): string
    {
        return $logical->physical ?? $logical->id;
    }

    private static function detach(mixed $v): mixed
    {
        if ($v instanceof \stdClass) {
            $out = new \stdClass();
            foreach ($v as $key => $value) {
                $out->$key = self::detach($value);
            }
            return $out;
        }
        if (is_array($v)) {
            return array_map(self::detach(...), $v);
        }
        if (
            is_object($v) && !$v instanceof \Alxarafe\Arp\Dictionary\ExactInteger
            && !$v instanceof \Alxarafe\Arp\Dictionary\Internal\ExactNumber
        ) {
            throw new \InvalidArgumentException('Decoded sources must use portable values');
        }
        return $v;
    }

    public static function pointer(string ...$parts): string
    {
        return '/' . implode('/', array_map(static fn($p) => str_replace(['~','/'], ['~0','~1'], $p), $parts));
    }

    private static function need(bool $ok, string $code, string $at, string $family = 'definition-invalid'): void
    {
        if (!$ok) {
            throw new ReadRejected(['family' => $family,'code' => 'CDS_READ_' . $code,'at' => $at]);
        }
    }

    /** Independent intake stage. Success contains document, failure contains one contractual issue. */
    public function parse(Source $source): array
    {
        try {
            if (strlen($source->content) > 1048576) {
                throw new Failure('DICTIONARY_LIMIT_EXCEEDED');
            }
            return ['valid' => true,'issues' => [],'document' => Parser::parse($source->content, $source->encoding)];
        } catch (Failure $e) {
            return ['valid' => false,'issues' => [['family' => 'definition-invalid',
                'code' => $e->errorCode === 'DICTIONARY_LIMIT_EXCEEDED' ? 'CDS_READ_LIMIT' : 'CDS_READ_SOURCE_INVALID',
                'at' => self::pointer('sources', $source->sourceId)]]];
        }
    }

    /** @param array<string,array<string,Source>> $sources Explicit trusted handles, not discovery. */
    public function resolveSources(array $sources, Catalog $dictionary): ReadResult
    {
        $prepared = $this->prepareSources($sources);
        return $prepared instanceof ReadResult ? $prepared : $this->resolve($prepared, $dictionary);
    }

    /** @param array<string,array<string,Source>> $sources Explicit trusted handles. */
    public function prepareSources(array $sources): \stdClass|ReadResult
    {
        if (array_sum(array_map('count', $sources)) > 256) {
            return ReadResult::failure('LIMIT', '/');
        }
        $bundle = new \stdClass();
        foreach (self::KINDS as $kind) {
            $bundle->$kind = new \stdClass();
            $entries = $sources[$kind] ?? [];
            ksort($entries, SORT_STRING);
            foreach ($entries as $handle => $source) {
                $parsed = $this->parse(new Source(
                    $source->providerId,
                    (string)$handle,
                    $source->encoding,
                    $source->content
                ));
                if (!$parsed['valid']) {
                    return new ReadResult($parsed);
                }
                $bundle->$kind->$handle = $parsed['document'];
            }
        }
        return $bundle;
    }

    public function resolve(object $bundle, Catalog $dictionary): ReadResult
    {
        try {
            $total = 0;
            foreach (self::KINDS as $kind) {
                $total += count((array)$bundle->$kind);
            }
            self::need($total <= 256, 'LIMIT', '/');
            // Count first, then detach caller-owned graphs before indexing or compiling.
            $bundle = self::detach($bundle);
            $indexes = [];
            foreach (self::KINDS as $kind) {
                $entries = (array)$bundle->$kind;
                ksort($entries, SORT_STRING);
                $indexes[$kind] = [];
                foreach ($entries as $handle => $doc) {
                    $at = self::pointer($kind, (string)$handle);
                    self::need(
                        Schema::accepts($doc, $this->schemas[$kind], $this->schemas[$kind]),
                        'SCHEMA_INVALID',
                        $at
                    );
                    self::need(!isset($indexes[$kind][$doc->id]), 'DUPLICATE_ID', $at);
                    $indexes[$kind][$doc->id] = [$doc,$at];
                }
            }
            foreach ($indexes['physical'] as [$doc,$at]) {
                $this->physical($doc, $at);
            }
            $models = [];
            ksort($indexes['logical'], SORT_STRING);
            foreach ($indexes['logical'] as $id => [$doc,$at]) {
                $physicalId = self::physicalId($doc);
                $overlays = $doc->fields ?? new \stdClass();
                self::need(isset($indexes['physical'][$physicalId]), 'REFERENCE_NOT_FOUND', $at . '/physical');
                $physical = $indexes['physical'][$physicalId][0];
                $columns = [];
                foreach ($physical->columns as $col) {
                    $columns[$col->name] = $col;
                }
                self::need(
                    !array_diff(array_keys((array)$overlays), array_keys($columns)),
                    'UNKNOWN_FIELD',
                    $at . '/fields'
                );
                ksort($columns, SORT_STRING);
                $fields = [];
                foreach ($columns as $name => $col) {
                    $fields[] = $this->field(
                        $col,
                        $overlays->$name ?? new \stdClass(),
                        $dictionary,
                        $at . self::pointer('fields', (string)$name)
                    );
                }
                $models[$id] = ['id' => $id,'physical' => $physical,'fields' => $fields];
            }
            $projected = [];
            ksort($indexes['projections'], SORT_STRING);
            foreach (array_keys($indexes['projections']) as $id) {
                $this->projection($id, [], $indexes['projections'], $models, $projected);
            }
            ksort($projected, SORT_STRING);
            return new ReadResult(['valid' => true,'issues' => [],'models' => array_values($models),
                'projections' => array_values($projected)]);
        } catch (ReadRejected $e) {
            return new ReadResult(['valid' => false,'issues' => [$e->issue]]);
        }
    }

    private static function bound(mixed $value, string $at): string
    {
        self::need(is_string($value) && strlen($value) <= 4096, 'LIMIT', $at);
        self::need(preg_match('/\A-?(?:0|[1-9][0-9]*)\z/D', $value) === 1, 'PROFILE_UNSUPPORTED', $at);
        return $value === '-0' ? '0' : $value;
    }

    private static function interval(object $constraints): bool
    {
        return !array_diff(array_keys((array)$constraints), [
            'bits','signed','minimum','maximum','exclusiveMinimum','exclusiveMaximum'
        ]);
    }

    private function physical(object $doc, string $at): void
    {
        self::need($doc->kind === 'table', 'PROFILE_UNSUPPORTED', $at . '/kind');
        self::need(count($doc->columns) <= 2048, 'LIMIT', $at . '/columns');
        $names = array_column($doc->columns, 'name');
        $ordinals = array_map(
            static fn($c) => (string)$c->ordinal,
            array_filter($doc->columns, static fn($c) => isset($c->ordinal))
        );
        self::need(count(array_unique($names)) === count($names)
            && count(array_unique($ordinals)) === count($ordinals), 'PHYSICAL_INVALID', $at . '/columns');
        foreach ($doc->columns as $i => $col) {
            $point = $at . '/columns/' . $i;
            $values = [];
            foreach (['minimum','maximum'] as $key) {
                if (isset($col->integerRange->$key)) {
                    $values[$key] = self::bound($col->integerRange->$key, $point . '/integerRange/' . $key);
                }
            }
            self::need(!isset($values['minimum'], $values['maximum'])
                || Number::compare($values['minimum'], $values['maximum']) <= 0, 'PHYSICAL_INVALID', $point);
            if (($col->scalarType ?? null) === 'INTEGER') {
                [$lo,$hi] = ['-9223372036854775808','18446744073709551615'];
                foreach ($values as $v) {
                    self::need(Number::compare($lo, $v) <= 0
                    && Number::compare($v, $hi) <= 0, 'PHYSICAL_INVALID', $point);
                }
            }
            if (isset($col->decimalGeometry)) {
                self::need(Number::compare(
                    (string)$col->decimalGeometry->scale,
                    (string)$col->decimalGeometry->precision
                ) <= 0, 'PHYSICAL_INVALID', $point);
            }
        }
        self::need(!array_diff($doc->primaryKey ?? [], $names), 'PHYSICAL_INVALID', $at);
        foreach ($doc->indexes ?? [] as $index) {
            self::need(!array_diff($index->columns, $names), 'PHYSICAL_INVALID', $at);
        }
        foreach ($doc->foreignKeys ?? [] as $key) {
            self::need(!array_diff($key->columns, $names)
            && count($key->columns) === count($key->target->columns), 'PHYSICAL_INVALID', $at);
        }
        foreach (['indexes','foreignKeys'] as $key) {
            $ids = array_column($doc->$key ?? [], 'name');
            self::need(count(array_unique($ids)) === count($ids), 'PHYSICAL_INVALID', $at . '/' . $key);
        }
    }

    private function field(object $col, object $overlay, Catalog $dictionary, string $at): array
    {
        $result = ['name' => $col->name,'physical' => $col,'compatibility' => 'not-verified'];
        $type = $col->scalarType ?? null;
        $intrinsic = new \stdClass();
        if (isset($overlay->dictionary)) {
            $resolved = $dictionary->resolve($overlay->dictionary);
            self::need($resolved['valid'], 'REFERENCE_NOT_FOUND', $at . '/dictionary');
            $element = $resolved['descriptor'];
            $type = $element->type;
            $intrinsic = clone ($element->constraints ?? new \stdClass());
            $result['dictionary'] = $overlay->dictionary;
            if (isset($element->enumValues)) {
                $result['enumValues'] = $element->enumValues;
            }
        } elseif ($type === 'INTEGER') {
            if (isset($col->integerRange->minimum, $col->integerRange->maximum)) {
                $intrinsic = (object)[
                    'minimum' => self::bound($col->integerRange->minimum, $at),
                    'maximum' => self::bound($col->integerRange->maximum, $at)
                ];
            } else {
                $type = null;
            }
        }
        if ($type !== null) {
            $result += ['type' => $type,'intrinsicConstraints' => $intrinsic,'constraints' => clone $intrinsic];
        }
        $context = $overlay->constraints ?? new \stdClass();
        if (isset($overlay->constraints)) {
            $result['contextualConstraints'] = $context;
        }
        if (
            $this->writeOperations && $type === 'STRING' && !isset($overlay->dictionary)
            && (array)$context
        ) {
            // Minimal CRUD may author a string length without introducing a dictionary element.
            self::need(
                array_keys((array)$context) === ['maximumLength'],
                'PROFILE_UNSUPPORTED',
                $at . '/constraints'
            );
            if (isset($col->characterLength->value)) {
                self::need(
                    Number::compare((string)$context->maximumLength, (string)$col->characterLength->value) <= 0,
                    'DOMAIN_NOT_REPRESENTABLE',
                    $at,
                    'physical-incompatible'
                );
            }
            $result['constraints']->maximumLength = $context->maximumLength;
        } elseif ((array)$context) {
            self::need($type === 'INTEGER' && self::interval($intrinsic), 'PROFILE_UNSUPPORTED', $at . '/constraints');
            self::need(
                !array_diff(array_keys((array)$context), ['minimum','maximum']),
                'PROFILE_UNSUPPORTED',
                $at . '/constraints'
            );
        }
        if ($this->writeOperations && $type === 'INTEGER' && !isset($overlay->dictionary) && (array)$context) {
            // An observed domain is storage evidence, not an authored dictionary restriction.
            // Check write representability before interpreting the overlay as a narrowing of the physical base.
            $bounds = [];
            foreach ($context as $key => $value) {
                $bounds[$key] = self::bound($value, $at . '/constraints/' . $key);
            }
            self::need(
                !isset($bounds['minimum'], $bounds['maximum'])
                || Number::compare($bounds['minimum'], $bounds['maximum']) <= 0,
                'CONSTRAINT_CONTRADICTION',
                $at . '/constraints'
            );
            foreach ($bounds as $value) {
                self::need(
                    Number::compare('-9223372036854775808', $value) <= 0
                    && Number::compare($value, '18446744073709551615') <= 0,
                    'CONSTRAINT_CONTRADICTION',
                    $at . '/constraints'
                );
            }
            if (isset($bounds['minimum'], $bounds['maximum'])) {
                try {
                    // Reject an impossible authored INTEGER domain before classifying storage capacity.
                    Integer::derive($bounds);
                } catch (Failure) {
                    self::need(false, 'CONSTRAINT_CONTRADICTION', $at . '/constraints');
                }
            }
            foreach ($bounds as $value) {
                self::need(
                    Number::compare($col->integerRange->minimum, $value) <= 0
                    && Number::compare($value, $col->integerRange->maximum) <= 0,
                    'DOMAIN_NOT_REPRESENTABLE',
                    $at,
                    'physical-incompatible'
                );
            }
        }
        if ($type === 'INTEGER') {
            try {
                $d = Integer::derive($intrinsic);
            } catch (Failure) {
                self::need(false, 'CONSTRAINT_CONTRADICTION', $at . '/constraints');
            }
            $lo = $d['minimum'];
            $hi = $d['maximum'];
            $result['constraints']->bits = $d['bits'];
            $result['constraints']->signed = $d['signed'];
            foreach (['minimum','maximum'] as $key) {
                if (isset($context->$key)) {
                    $value = self::bound($context->$key, $at . '/constraints/' . $key);
                    self::need($key === 'minimum' ? Number::compare($value, $lo) >= 0
                        : Number::compare($value, $hi) <= 0, 'CONSTRAINT_WEAKENING', $at . '/constraints/' . $key);
                    if ($key === 'minimum') {
                        $lo = $value;
                    } else {
                        $hi = $value;
                    }
                }
            }
            self::need(Number::compare($lo, $hi) <= 0, 'CONSTRAINT_CONTRADICTION', $at . '/constraints');
            $result['constraints']->minimum = $lo;
            $result['constraints']->maximum = $hi;
            unset($result['constraints']->exclusiveMinimum, $result['constraints']->exclusiveMaximum);
            if (($col->scalarType ?? null) === 'INTEGER' && self::interval($intrinsic)) {
                $plo = $col->integerRange->minimum ?? null;
                $phi = $col->integerRange->maximum ?? null;
                self::need(
                    ($plo === null || Number::compare($plo, $lo) <= 0)
                    && ($phi === null || Number::compare($hi, $phi) <= 0),
                    'DOMAIN_NOT_REPRESENTABLE',
                    $at,
                    'physical-incompatible'
                );
                if ($plo !== null && $phi !== null) {
                    $result['compatibility'] = 'compatible';
                }
            }
        }
        foreach (['label','description','hint'] as $key) {
            if (isset($overlay->$key)) {
                $result[$key] = $overlay->$key;
            }
        }
        return $result;
    }

    private function projection(string $id, array $stack, array $index, array $models, array &$out): array
    {
        [$doc,$at] = $index[$id];
        self::need(!in_array($id, $stack, true), 'REFERENCE_CYCLE', $at . '/source');
        self::need(count($stack) < 64, 'LIMIT', $at . '/source');
        if (isset($doc->source->entity)) {
            $entity = $doc->source->entity;
            self::need(isset($models[$entity]), 'REFERENCE_NOT_FOUND', $at . '/source');
            $fields = $models[$entity]['fields'];
            $operations = $doc->operations ?? ['LIST','GET','CREATE','UPDATE','DELETE'];
        } else {
            $parentId = $doc->source->projection;
            self::need(isset($index[$parentId]), 'REFERENCE_NOT_FOUND', $at . '/source');
            $parent = $this->projection($parentId, [...$stack,$id], $index, $models, $out);
            $entity = $parent['entity'];
            $fields = $parent['fields'];
            $operations = $doc->operations ?? $parent['operations'];
            self::need(!array_diff($operations, $parent['operations']), 'OPERATION_EXPANSION', $at . '/operations');
        }
        self::need(
            !array_diff($operations, $this->writeOperations
                ? ['LIST','GET','CREATE','UPDATE','DELETE'] : ['LIST','GET']),
            'OPERATION_UNSUPPORTED',
            $at . '/operations',
            'operation-not-allowed'
        );
        $available = array_column($fields, null, 'name');
        self::need(!array_diff($doc->fields, array_keys($available)), 'FIELD_NOT_EXPOSED', $at . '/fields');
        $selected = [];
        foreach ($doc->fields as $name) {
            $field = $available[$name];
            $public = array_diff_key($field, array_flip(['physical','intrinsicConstraints','contextualConstraints']));
            if (isset($field['physical']) && property_exists($field['physical'], 'nullable')) {
                $public['nullable'] = $field['physical']->nullable;
            }
            $selected[] = $public;
        }
        return $out[$id] = ['id' => $id,'source' => $doc->source,'entity' => $entity,
            'fields' => $selected,'operations' => $operations];
    }
}
