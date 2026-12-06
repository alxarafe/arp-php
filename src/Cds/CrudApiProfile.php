<?php

declare(strict_types=1);

namespace Alxarafe\Arp\Dictionary\Cds;

use Alxarafe\Arp\Dictionary\Internal\{Parser,Projection,Schema};

/** Request-local description of capabilities; the executor still authorizes each invocation and result. */
final class CrudApiProfile
{
    /** The probe is server-owned, must not execute DML, and must fail closed on unknown provider capabilities. */
    public function __construct(
        private readonly ReadCatalog $catalog,
        private readonly array $active,
        private readonly \Closure $authorizer,
        private readonly \Closure $probe
    ) {
    }

    public function targets(array $context): array
    {
        $targets = [];
        foreach (array_keys($this->active) as $target) {
            $metadata = $this->metadata($target, $context);
            if ($metadata !== null) {
                $targets[] = ['target' => $target, 'label' => $metadata['label']];
            }
        }
        return ['apiVersion' => 'arp.targets/v1', 'targets' => $targets];
    }

    public function metadata(string $target, array $context): ?array
    {
        try {
            return $this->describe($target, $context);
        } catch (\Throwable) {
            // Neither policy nor physical/configuration details belong in an unavailable response.
            return null;
        }
    }

    private function describe(string $target, array $context): ?array
    {
        $registration = $this->active[$target] ?? null;
        if ($registration === null || preg_match('/\A[A-Za-z][A-Za-z0-9_-]*(\.[A-Za-z][A-Za-z0-9_-]*)+\z/D', $target) !== 1) {
            return null;
        }
        $snapshot = $this->catalog->resolve();
        if (
            !$snapshot->valid || !is_string($context['identity'] ?? null)
            || !is_string($context['policyRevision'] ?? null)
        ) {
            return null;
        }
        $projection = ListGetHost::find($snapshot->projection()->projections, $registration['projection']);
        $model = ListGetHost::find($snapshot->projection()->models, $projection->entity);
        $visible = array_column($projection->fields, 'name');
        $keys = $model->physical->primaryKey;
        $fields = array_column($model->fields, null, 'name');
        // Opaque references have request-local lifetime. Do not promise their use across HTTP requests.
        if (!$keys || array_diff($keys, $visible) || $registration['fields'] !== $visible) {
            return null;
        }
        foreach ($visible as $name) {
            if (!in_array($fields[$name]->type ?? null, ['INTEGER','STRING','TEXT'], true)) {
                return null;
            }
        }
        $effective = [];
        foreach (['LIST','GET','CREATE','UPDATE','DELETE'] as $operation) {
            if (
                !in_array($operation, $projection->operations, true)
                || !in_array($operation, $registration['operations'], true)
                || ($this->catalog instanceof PublishedTargets
                    && !$this->catalog->permits($target, $operation, $registration))
            ) {
                continue;
            }
            $access = ($this->authorizer)($target, $operation, $context);
            if (
                ($access['allowed'] ?? false) !== true || !is_array($access['fields'] ?? null)
                || !($access['equalities'] ?? null) instanceof \stdClass
            ) {
                continue;
            }
            $writable = $access['writableFields'] ?? $access['fields'];
            if (!is_array($writable)) {
                continue;
            }
            // Current readers require every projection field, not a partially authorized projection.
            if (in_array($operation, ['LIST','GET','DELETE'], true) && array_diff($visible, $access['fields'])) {
                continue;
            }
            if (!in_array($operation, ['LIST','GET'], true)) {
                // Compound writes and generated identities remain outside the accredited HTTP profile.
                if (count($keys) !== 1 || array_diff($keys, $access['fields'])) {
                    continue;
                }
                $supported = true;
                foreach ($model->fields as $field) {
                    if (
                        !in_array($field->type ?? null, ['INTEGER','STRING','TEXT'], true)
                        || ($field->physical->generated ?? false) || ($field->physical->identity ?? false)
                    ) {
                        $supported = false;
                    }
                    if (
                        $operation === 'CREATE' && self::required($field, $keys)
                        && (!in_array($field->name, $visible, true)
                            || !in_array($field->name, $writable, true))
                    ) {
                        $supported = false;
                    }
                }
                if (!$supported || ($operation === 'UPDATE' && !array_diff(array_intersect($visible, $writable), $keys))) {
                    continue;
                }
            }
            try {
                if (($this->probe)($snapshot, $registration, $operation, $access) !== true) {
                    continue;
                }
            } catch (\Throwable) {
                continue;
            }
            $effective[$operation] = $access + ['writableFields' => $writable];
        }
        // Reconciliation and the baseline/consent flows require a complete authorized GET.
        if (!isset($effective['GET'])) {
            unset($effective['CREATE'], $effective['UPDATE'], $effective['DELETE']);
        }
        // Complete displayed state is the only DELETE coverage accredited by this profile.
        if (array_diff(array_keys($fields), $visible)) {
            unset($effective['DELETE']);
        }
        if (!$effective) {
            return null;
        }
        $public = [];
        foreach ($visible as $name) {
            $field = $fields[$name];
            $operations = [];
            foreach ($effective as $operation => $access) {
                if (
                    in_array($operation, ['LIST','GET'], true)
                    || ($operation === 'CREATE' && in_array($name, $access['writableFields'], true))
                    || ($operation === 'UPDATE' && !in_array($name, $keys, true)
                        && in_array($name, $access['writableFields'], true))
                ) {
                    $operations[] = $operation;
                }
            }
            if (!$operations) {
                continue;
            }
            $constraintNames = $field->type === 'INTEGER' ? ['minimum','maximum','multipleOf']
                : ['minimumLength','maximumLength','pattern'];
            $public[] = ['name' => $name, 'label' => $field->label ?? $name, 'type' => $field->type,
                'nullable' => $field->physical->nullable, 'key' => in_array($name, $keys, true),
                'constraints' => (object)array_intersect_key((array)$field->constraints, array_flip($constraintNames)),
                'requiredOnCreate' => isset($effective['CREATE']) && self::required($field, $keys),
                'operations' => $operations];
        }
        $default = $registration['defaultLimit'];
        $max = $registration['maxLimit'];
        if (!$public || !is_int($default) || !is_int($max) || $default < 1 || $default > $max || $max > 100) {
            return null;
        }
        $metadata = ['apiVersion' => 'arp.metadata/v1', 'target' => $target, 'label' => $target,
            'operations' => array_keys($effective), 'fields' => $public,
            'identity' => ['kind' => 'components', 'fields' => $keys],
            'pagination' => ['defaultLimit' => $default, 'maxLimit' => $max]];
        $schema = Parser::parse(file_get_contents(__DIR__ . '/schemas/api/v1/metadata.schema.json'), 'json');
        return Schema::accepts(Parser::parse(Projection::encode($metadata), 'json'), $schema, $schema)
            ? $metadata : null;
    }

    /** Presence follows CrudHost's proven omission rule, not nullability alone or unverified defaults. */
    private static function required(object $field, array $keys): bool
    {
        return in_array($field->name, $keys, true) || !($field->physical->nullable ?? false);
    }
}
