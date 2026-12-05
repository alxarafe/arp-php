<?php

declare(strict_types=1);

namespace Alxarafe\Arp\Dictionary\Internal;

final class Schema
{
    /** Interpreter for the keywords used by the pinned authoring and configuration schemas only. */
    public static function accepts(mixed $v, object $s, object $root): bool
    {
        if (isset($s->{'$ref'})) {
            $ref = $root;
            foreach (explode('/', substr($s->{'$ref'}, 2)) as $part) {
                $ref = $ref->$part;
            }
            return self::accepts($v, $ref, $root);
        }
        if (isset($s->oneOf)) {
            $n = 0;
            foreach ($s->oneOf as $option) {
                if (self::accepts($v, $option, $root)) {
                    ++$n;
                }
            }
            if ($n !== 1) {
                return false;
            }
        }
        if (isset($s->const) && $v !== $s->const) {
            return false;
        }
        if (isset($s->enum) && !in_array($v, $s->enum, true)) {
            return false;
        }
        if (isset($s->type)) {
            $ok = match ($s->type) {
                'object' => $v instanceof \stdClass,
                'array' => is_array($v),
                'string' => is_string($v),
                'boolean' => is_bool($v),
                'integer' => is_int($v) || $v instanceof \Alxarafe\Arp\Dictionary\ExactInteger,
                default => throw new \LogicException('Unsupported schema keyword type')
            };
            if (!$ok) {
                return false;
            }
        }
        if (is_string($v)) {
            $length = preg_match_all('/./us', $v);
            if (isset($s->minLength) && $length < $s->minLength) {
                return false;
            }
            if (isset($s->maxLength) && $length > $s->maxLength) {
                return false;
            }
            if (isset($s->pattern) && preg_match('~' . str_replace('~', '\\~', $s->pattern) . '~u', $v) !== 1) {
                return false;
            }
        }
        if (is_int($v) || $v instanceof \Alxarafe\Arp\Dictionary\ExactInteger) {
            if (isset($s->minimum) && Number::compare((string)$v, (string)$s->minimum) < 0) {
                return false;
            }
        }
        if ($v instanceof \stdClass) {
            foreach ($s->required ?? [] as $key) {
                if (!property_exists($v, $key)) {
                    return false;
                }
            }
            if (isset($s->minProperties) && count((array)$v) < $s->minProperties) {
                return false;
            }
            foreach ($v as $key => $value) {
                if (isset($s->propertyNames) && !self::accepts((string)$key, $s->propertyNames, $root)) {
                    return false;
                }
                $child = $s->properties->$key ?? $s->additionalProperties ?? null;
                if ($child === false) {
                    return false;
                }
                if (is_object($child) && !self::accepts($value, $child, $root)) {
                    return false;
                }
            }
        }
        if (is_array($v)) {
            if (isset($s->minItems) && count($v) < $s->minItems) {
                return false;
            }
            if (
                ($s->uniqueItems ?? false)
                && count(array_unique(array_map(Projection::encode(...), $v))) !== count($v)
            ) {
                return false;
            }
            foreach ($v as $item) {
                if (isset($s->items) && !self::accepts($item, $s->items, $root)) {
                    return false;
                }
            }
        }
        return true;
    }
}
