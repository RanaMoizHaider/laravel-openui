<?php

namespace RMH\OpenUI\Support;

use InvalidArgumentException;

class ComponentRegistry
{
    /**
     * Valid base prop types (before optional '?' suffix).
     */
    private const VALID_BASE_TYPES = [
        'string', 'int', 'float', 'bool', 'array',
    ];

    /**
     * @var array<string, array<string, string>>
     */
    protected array $components = [];

    public function loadFromConfig(array $components): static
    {
        foreach ($components as $name => $props) {
            $this->register($name, $props);
        }

        return $this;
    }

    /**
     * Register a component with its prop schema.
     *
     * @param  array<string, string>  $props
     *
     * @throws InvalidArgumentException if any prop type is invalid.
     */
    public function register(string $name, array $props): static
    {
        foreach ($props as $prop => $type) {
            $this->validatePropType($prop, $type);
        }

        $this->components[$name] = $props;

        return $this;
    }

    /**
     * Register multiple components at once.
     *
     * @param  array<string, array<string, string>>  $library
     */
    public function registerMany(array $library): static
    {
        foreach ($library as $name => $props) {
            $this->register($name, $props);
        }

        return $this;
    }

    /**
     * Remove a registered component by name.
     * Silently does nothing if the component is not registered.
     */
    public function remove(string $name): static
    {
        unset($this->components[$name]);

        return $this;
    }

    /**
     * Remove all registered components.
     */
    public function reset(): static
    {
        $this->components = [];

        return $this;
    }

    public function has(string $name): bool
    {
        return isset($this->components[$name]);
    }

    public function get(string $name): array
    {
        if (! $this->has($name)) {
            throw new InvalidArgumentException("OpenUI component [{$name}] is not registered.");
        }

        return $this->components[$name];
    }

    /**
     * @return array<string, array<string, string>>
     */
    public function all(): array
    {
        return $this->components;
    }

    public function isEmpty(): bool
    {
        return empty($this->components);
    }

    /**
     * Produce a canonical signature string used for cache-key generation.
     */
    public function signature(): string
    {
        $sorted = $this->components;
        ksort($sorted);

        return md5(serialize($sorted));
    }

    /**
     * Validate a single prop type string.
     *
     * Accepted formats:
     *   - 'string', 'int', 'float', 'bool', 'array'          (required)
     *   - 'string?', 'int?', 'float?', 'bool?', 'array?'     (optional)
     *   - 'string[]', 'int[]', 'float[]', 'bool[]', 'array[]' (primitive arrays)
     *   - 'ComponentName[]'                                    (component ref array, required)
     *   - 'ComponentName[]?'                                   (component ref array, optional)
     *   - 'enum:a|b|c'                                         (required)
     *   - 'enum:a|b|c?'                                        (optional)
     *
     * @throws InvalidArgumentException
     */
    protected function validatePropType(string $prop, string $type): void
    {
        $required = ! str_ends_with($type, '?');
        $base = rtrim($type, '?');

        if (str_starts_with($base, 'enum:')) {
            $variants = substr($base, 5);
            if ($variants === '' || str_starts_with($variants, '|') || str_ends_with($variants, '|')) {
                throw new InvalidArgumentException(
                    "OpenUI prop [{$prop}] has invalid enum type [{$type}]. ".
                    "Use 'enum:variant1|variant2|...' with at least one variant."
                );
            }

            return;
        }

        if (str_ends_with($base, '[]')) {
            $innerType = substr($base, 0, -2);

            if (in_array($innerType, self::VALID_BASE_TYPES, true)) {
                return;
            }

            if ($innerType === '' || ! preg_match('/^[A-Z][A-Za-z0-9]*$/', $innerType)) {
                throw new InvalidArgumentException(
                    "OpenUI prop [{$prop}] has invalid array type [{$type}]. ".
                    "Use 'string[]', 'int[]', 'float[]', 'bool[]', 'array[]', or 'ComponentName[]' (PascalCase)."
                );
            }

            return;
        }

        if (! in_array($base, self::VALID_BASE_TYPES, true)) {
            throw new InvalidArgumentException(
                "OpenUI prop [{$prop}] has unknown type [{$type}]. ".
                "Valid types: string, int, float, bool, array, string[], int[], ComponentName[], enum:a|b|c (append '?' for optional)."
            );
        }
    }
}
