<?php

namespace RMH\OpenUI\Support;

class SchemaExporter
{
    public function __construct(
        protected ComponentRegistry $registry,
    ) {}

    public function toArray(): array
    {
        $schema = [];

        foreach ($this->registry->all() as $componentName => $props) {
            $schema[$componentName] = [];

            foreach ($props as $propName => $type) {
                $schema[$componentName][$propName] = $this->parsePropType($type);
            }
        }

        return $schema;
    }

    public function toJson(bool $pretty = false): string
    {
        return json_encode($this->toArray(), $pretty ? JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES : 0);
    }

    public function toTypeScript(): string
    {
        $components = $this->registry->all();

        if (empty($components)) {
            return $this->buildTypeScriptHeader()."export const openUIComponents = {} as const;\n\nexport type OpenUIComponentName = never;\n";
        }

        $lines = [];
        $lines[] = $this->buildTypeScriptHeader();
        $lines[] = 'export const openUIComponents = {';

        foreach ($components as $componentName => $props) {
            $lines[] = "  {$componentName}: {";

            foreach ($props as $propName => $type) {
                $parsed = $this->parsePropType($type);
                $tsType = $this->toTsType($parsed);
                $required = $parsed['required'] ? 'true' : 'false';
                $lines[] = "    {$propName}: { type: '{$tsType}', required: {$required} },";
            }

            $lines[] = '  },';
        }

        $lines[] = '} as const;';
        $lines[] = '';
        $lines[] = 'export type OpenUIComponentName = keyof typeof openUIComponents;';

        return implode("\n", $lines)."\n";
    }

    public function toZod(): string
    {
        $components = $this->registry->all();

        if (empty($components)) {
            return $this->buildTypeScriptHeader()."import { z } from 'zod';\n\nexport const openUISchema = z.object({});\n";
        }

        $lines = [];
        $lines[] = $this->buildTypeScriptHeader();
        $lines[] = "import { z } from 'zod';";
        $lines[] = '';

        foreach ($components as $componentName => $props) {
            $lines[] = "export const {$componentName}Schema = z.object({";

            foreach ($props as $propName => $type) {
                $parsed = $this->parsePropType($type);
                $zodType = $this->toZodType($parsed);
                $lines[] = "  {$propName}: {$zodType},";
            }

            $lines[] = '});';
            $lines[] = '';
        }

        $lines[] = 'export const openUISchema = z.object({';
        foreach ($components as $componentName => $props) {
            $lines[] = "  {$componentName}: {$componentName}Schema,";
        }
        $lines[] = '});';
        $lines[] = '';
        $lines[] = 'export type OpenUIComponentName = keyof typeof openUISchema.shape;';

        return implode("\n", $lines)."\n";
    }

    protected function parsePropType(string $type): array
    {
        $required = ! str_ends_with($type, '?');
        $baseType = rtrim($type, '?');

        if (str_starts_with($baseType, 'enum:')) {
            $variants = explode('|', substr($baseType, 5));

            return [
                'type' => 'enum',
                'variants' => $variants,
                'required' => $required,
                'raw' => $type,
            ];
        }

        if (str_ends_with($baseType, '[]')) {
            $innerType = substr($baseType, 0, -2);

            if (in_array($innerType, ['string', 'int', 'float', 'bool', 'array'], true)) {
                return [
                    'type' => 'primitiveArray',
                    'innerType' => $innerType,
                    'required' => $required,
                    'raw' => $type,
                ];
            }

            return [
                'type' => 'componentArray',
                'component' => $innerType,
                'required' => $required,
                'raw' => $type,
            ];
        }

        return [
            'type' => $baseType,
            'required' => $required,
            'raw' => $type,
        ];
    }

    protected function toTsType(array $parsed): string
    {
        $type = match ($parsed['type']) {
            'string' => 'string',
            'int', 'float' => 'number',
            'bool' => 'boolean',
            'array' => 'unknown[]',
            'enum' => implode('|', array_map(fn ($v) => "'{$v}'", $parsed['variants'])),
            'primitiveArray' => $this->primitiveToTsType($parsed['innerType']).'[]',
            'componentArray' => "{$parsed['component']}[]",
            default => 'unknown',
        };

        return $type;
    }

    protected function primitiveToTsType(string $type): string
    {
        return match ($type) {
            'string' => 'string',
            'int', 'float' => 'number',
            'bool' => 'boolean',
            'array' => 'unknown',
            default => 'unknown',
        };
    }

    protected function toZodType(array $parsed): string
    {
        $zod = match ($parsed['type']) {
            'string' => 'z.string()',
            'int' => 'z.number().int()',
            'float' => 'z.number()',
            'bool' => 'z.boolean()',
            'array' => 'z.array(z.unknown())',
            'enum' => 'z.enum(['.implode(', ', array_map(fn ($v) => "'{$v}'", $parsed['variants'])).'])',
            'primitiveArray' => 'z.array('.$this->primitiveToZodType($parsed['innerType']).')',
            'componentArray' => "z.array(z.unknown()).describe('{$parsed['component']}[]')",
            default => 'z.unknown()',
        };

        if (! $parsed['required']) {
            $zod .= '.optional()';
        }

        return $zod;
    }

    protected function primitiveToZodType(string $type): string
    {
        return match ($type) {
            'string' => 'z.string()',
            'int' => 'z.number().int()',
            'float' => 'z.number()',
            'bool' => 'z.boolean()',
            'array' => 'z.unknown()',
            default => 'z.unknown()',
        };
    }

    protected function buildTypeScriptHeader(): string
    {
        $timestamp = date('Y-m-d H:i:s');

        return "// Auto-generated by laravel-openui on {$timestamp}\n// Do not edit this file manually.\n\n";
    }
}
