<?php

namespace RMH\OpenUI\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RMH\OpenUI\Support\ComponentRegistry;
use RMH\OpenUI\Support\SchemaExporter;

class SchemaExporterTest extends TestCase
{
    private function makeExporter(array $components = []): SchemaExporter
    {
        $registry = new ComponentRegistry;
        $registry->loadFromConfig($components);

        return new SchemaExporter($registry);
    }

    // -----------------------------------------------------------------------
    // toArray()
    // -----------------------------------------------------------------------

    public function test_to_array_returns_parsed_components(): void
    {
        $exporter = $this->makeExporter([
            'Card' => ['title' => 'string', 'count' => 'int?'],
        ]);

        $schema = $exporter->toArray();

        $this->assertEquals([
            'Card' => [
                'title' => ['type' => 'string', 'required' => true, 'raw' => 'string'],
                'count' => ['type' => 'int', 'required' => false, 'raw' => 'int?'],
            ],
        ], $schema);
    }

    public function test_to_array_handles_enum(): void
    {
        $exporter = $this->makeExporter([
            'Alert' => ['type' => 'enum:info|warning|error'],
        ]);

        $schema = $exporter->toArray();

        $this->assertEquals('enum', $schema['Alert']['type']['type']);
        $this->assertEquals(['info', 'warning', 'error'], $schema['Alert']['type']['variants']);
    }

    public function test_to_array_handles_primitive_array(): void
    {
        $exporter = $this->makeExporter([
            'List' => ['items' => 'string[]'],
        ]);

        $schema = $exporter->toArray();

        $this->assertEquals('primitiveArray', $schema['List']['items']['type']);
        $this->assertEquals('string', $schema['List']['items']['innerType']);
    }

    public function test_to_array_handles_component_array(): void
    {
        $exporter = $this->makeExporter([
            'Carousel' => ['cards' => 'Card[]'],
        ]);

        $schema = $exporter->toArray();

        $this->assertEquals('componentArray', $schema['Carousel']['cards']['type']);
        $this->assertEquals('Card', $schema['Carousel']['cards']['component']);
    }

    // -----------------------------------------------------------------------
    // toJson()
    // -----------------------------------------------------------------------

    public function test_to_json_returns_valid_json(): void
    {
        $exporter = $this->makeExporter(['Card' => ['title' => 'string']]);

        $json = $exporter->toJson();
        $decoded = json_decode($json, true);

        $this->assertArrayHasKey('Card', $decoded);
    }

    // -----------------------------------------------------------------------
    // toTypeScript()
    // -----------------------------------------------------------------------

    public function test_to_type_script_generates_types(): void
    {
        $exporter = $this->makeExporter([
            'Card' => ['title' => 'string', 'count' => 'int?'],
        ]);

        $ts = $exporter->toTypeScript();

        $this->assertStringContainsString('export const openUIComponents', $ts);
        $this->assertStringContainsString('Card: {', $ts);
        $this->assertStringContainsString("title: { type: 'string', required: true }", $ts);
        $this->assertStringContainsString("count: { type: 'number', required: false }", $ts);
        $this->assertStringContainsString('export type OpenUIComponentName', $ts);
    }

    public function test_to_type_script_handles_enum(): void
    {
        $exporter = $this->makeExporter([
            'Alert' => ['type' => 'enum:info|warning'],
        ]);

        $ts = $exporter->toTypeScript();

        $this->assertStringContainsString("'info'|'warning'", $ts);
    }

    public function test_to_type_script_handles_primitive_array(): void
    {
        $exporter = $this->makeExporter([
            'List' => ['items' => 'string[]'],
        ]);

        $ts = $exporter->toTypeScript();

        $this->assertStringContainsString("type: 'string[]'", $ts);
    }

    public function test_to_type_script_empty_components(): void
    {
        $exporter = $this->makeExporter([]);

        $ts = $exporter->toTypeScript();

        $this->assertStringContainsString('openUIComponents = {} as const', $ts);
        $this->assertStringContainsString('type OpenUIComponentName = never', $ts);
    }

    // -----------------------------------------------------------------------
    // toZod()
    // -----------------------------------------------------------------------

    public function test_to_zod_generates_zod_schemas(): void
    {
        $exporter = $this->makeExporter([
            'Card' => ['title' => 'string', 'count' => 'int?'],
        ]);

        $zod = $exporter->toZod();

        $this->assertStringContainsString("import { z } from 'zod'", $zod);
        $this->assertStringContainsString('export const CardSchema = z.object', $zod);
        $this->assertStringContainsString('title: z.string()', $zod);
        $this->assertStringContainsString('count: z.number().int().optional()', $zod);
        $this->assertStringContainsString('export const openUISchema', $zod);
    }

    public function test_to_zod_handles_enum(): void
    {
        $exporter = $this->makeExporter([
            'Alert' => ['type' => 'enum:info|warning'],
        ]);

        $zod = $exporter->toZod();

        $this->assertStringContainsString("z.enum(['info', 'warning'])", $zod);
    }

    public function test_to_zod_handles_primitive_array(): void
    {
        $exporter = $this->makeExporter([
            'List' => ['items' => 'string[]'],
        ]);

        $zod = $exporter->toZod();

        $this->assertStringContainsString('items: z.array(z.string())', $zod);
    }

    public function test_to_zod_component_arrays_remain_valid_typescript(): void
    {
        $exporter = $this->makeExporter([
            'Carousel' => ['cards' => 'Card[]'],
        ]);

        $zod = $exporter->toZod();

        $this->assertStringContainsString("cards: z.array(z.unknown()).describe('Card[]'),", $zod);
        $this->assertStringNotContainsString('// TODO', $zod);
    }

    public function test_to_zod_empty_components(): void
    {
        $exporter = $this->makeExporter([]);

        $zod = $exporter->toZod();

        $this->assertStringContainsString('openUISchema = z.object({})', $zod);
    }
}
