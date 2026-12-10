<?php

namespace RMH\OpenUI\Presets;

use InvalidArgumentException;

class PresetRepository
{
    /** Preset name that disables preset loading. */
    public const NONE = 'none';

    /**
     * @var array<string, class-string<object>>
     */
    protected static array $presets = [
        ShadcnPreset::NAME => ShadcnPreset::class,
    ];

    /**
     * @return list<string>
     */
    public static function names(): array
    {
        return array_keys(self::$presets);
    }

    public static function has(string $name): bool
    {
        return isset(self::$presets[$name]);
    }

    /**
     * Resolve a preset name to its component definitions.
     * 'none' (or an empty value) resolves to an empty library.
     *
     * @return array<string, array<string, string>>
     *
     * @throws InvalidArgumentException when the preset is unknown.
     */
    public static function components(?string $name): array
    {
        if ($name === null || $name === '' || $name === self::NONE) {
            return [];
        }

        if (! self::has($name)) {
            throw new InvalidArgumentException(
                "Unknown OpenUI preset [{$name}]. Available presets: ".implode(', ', [...self::names(), self::NONE]).'.'
            );
        }

        return (self::$presets[$name])::components();
    }
}
