<?php

namespace App\Services\Ai;

/**
 * Validador del subconjunto de JSON Schema que usan las tareas de IA:
 * type (también varios tipos), properties, required, additionalProperties: false, items, enum y anyOf.
 * Devuelve la lista de errores (vacía si es válido).
 */
class JsonSchemaValidator
{
    /** @return string[] */
    public function errors(mixed $value, array $schema, string $path = '$'): array
    {
        if (isset($schema['anyOf'])) {
            foreach ($schema['anyOf'] as $option) {
                if ($this->errors($value, $option, $path) === []) {
                    return [];
                }
            }

            return ["{$path}: no coincide con ninguna opción"];
        }

        if (isset($schema['type'])) {
            $types = (array) $schema['type'];
            if (! $this->matchesAnyType($value, $types)) {
                return ["{$path}: se esperaba ".implode('|', $types)];
            }
        }

        if (isset($schema['enum']) && ! in_array($value, $schema['enum'], true)) {
            return ["{$path}: valor no permitido"];
        }

        $errors = [];
        if (is_array($value) && ! array_is_list($value) || (is_array($value) && $value === [] && in_array('object', (array) ($schema['type'] ?? []), true))) {
            foreach ($schema['required'] ?? [] as $key) {
                if (! array_key_exists($key, $value)) {
                    $errors[] = "{$path}.{$key}: falta";
                }
            }
            $props = $schema['properties'] ?? [];
            foreach ($value as $key => $v) {
                if (isset($props[$key])) {
                    $errors = array_merge($errors, $this->errors($v, $props[$key], "{$path}.{$key}"));
                } elseif (($schema['additionalProperties'] ?? true) === false) {
                    $errors[] = "{$path}.{$key}: propiedad no permitida";
                }
            }
        } elseif (is_array($value) && isset($schema['items'])) {
            foreach ($value as $i => $item) {
                $errors = array_merge($errors, $this->errors($item, $schema['items'], "{$path}[{$i}]"));
            }
        }

        return $errors;
    }

    private function matchesAnyType(mixed $value, array $types): bool
    {
        foreach ($types as $t) {
            $ok = match ($t) {
                'object' => is_array($value) && ($value === [] || ! array_is_list($value)),
                'array' => is_array($value) && array_is_list($value),
                'string' => is_string($value),
                'integer' => is_int($value),
                'number' => is_int($value) || is_float($value),
                'boolean' => is_bool($value),
                'null' => $value === null,
                default => false,
            };
            if ($ok) {
                return true;
            }
        }

        return false;
    }
}
