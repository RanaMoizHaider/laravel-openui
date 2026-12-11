<?php

namespace RMH\OpenUI\Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RMH\OpenUI\Support\ComponentRegistry;
use RMH\OpenUI\Support\LibrarySpecBuilder;

class LibrarySpecBuilderTest extends TestCase
{
    private function builder(array $components = []): LibrarySpecBuilder
    {
        $registry = new ComponentRegistry;
        $registry->loadFromConfig($components);

        return new LibrarySpecBuilder($registry);
    }

    private function sample(): LibrarySpecBuilder
    {
        return $this->builder([
            'Card' => [
                '_description' => 'A container',
                'title' => ['type' => 'string', 'description' => 'Heading text'],
                'children' => 'Button[]',
            ],
            'Button' => [
                '_description' => "A clickable\n   button",
                'label' => 'string',
                'variant' => 'enum:primary|secondary?',
                'count' => 'int?',
                'ratio' => 'float?',
                'on' => 'bool?',
                'tags' => 'string[]?',
                'raw' => 'array?',
            ],
        ]);
    }

    public function test_builds_schema_properties_and_defs(): void
    {
        $spec = $this->sample()->toArray();

        $this->assertSame(['$ref' => '#/$defs/Card'], $spec['schema']['properties']['Card']);
        $card = $spec['schema']['$defs']['Card'];
        $this->assertSame('object', $card['type']);
        $this->assertSame('A container', $card['description']);
        $this->assertSame(['title', 'children'], array_keys($card['properties']));
        $this->assertSame(['title', 'children'], $card['required']);
        $this->assertSame(['type' => 'string', 'description' => 'Heading text'], $card['properties']['title']);
        $this->assertSame(['type' => 'array', 'items' => ['$ref' => '#/$defs/Button']], $card['properties']['children']);
    }

    public function test_maps_primitive_types_and_optional_props(): void
    {
        $button = $this->sample()->toArray()['schema']['$defs']['Button'];

        $this->assertSame(['label'], $button['required']);
        $this->assertSame(['type' => 'string', 'enum' => ['primary', 'secondary']], $button['properties']['variant']);
        $this->assertSame(['type' => 'integer'], $button['properties']['count']);
        $this->assertSame(['type' => 'number'], $button['properties']['ratio']);
        $this->assertSame(['type' => 'boolean'], $button['properties']['on']);
        $this->assertSame(['type' => 'array', 'items' => ['type' => 'string']], $button['properties']['tags']);
        $this->assertSame(['type' => 'array'], $button['properties']['raw']);
    }

    public function test_signatures_and_descriptions(): void
    {
        $components = $this->sample()->toArray()['components'];

        $this->assertSame('Card(title: string, children: Button[])', $components['Card']['signature']);
        $this->assertSame('A container', $components['Card']['description']);
        $this->assertSame(
            'Button(label: string, variant?: "primary" | "secondary", count?: number, ratio?: number, on?: boolean, tags?: string[], raw?: any[])',
            $components['Button']['signature'],
        );
        $this->assertSame('A clickable button', $components['Button']['description']);
    }

    public function test_component_without_description_omits_it(): void
    {
        $spec = $this->builder(['Badge' => ['text' => 'string']])->toArray();

        $this->assertArrayNotHasKey('description', $spec['components']['Badge']);
        $this->assertArrayNotHasKey('description', $spec['schema']['$defs']['Badge']);
    }

    public function test_component_with_no_props_encodes_empty_object(): void
    {
        $json = $this->builder(['Divider' => []])->toJson();

        $this->assertStringContainsString('"properties":{}', $json);
        $this->assertSame('Divider()', json_decode($json, true)['components']['Divider']['signature']);
    }

    public function test_unregistered_component_ref_falls_back_to_any(): void
    {
        $spec = $this->builder(['Card' => ['kids' => 'Ghost[]']])->toArray();

        $this->assertSame('Card(kids: any[])', $spec['components']['Card']['signature']);
        $this->assertEquals(new \stdClass, $spec['schema']['$defs']['Card']['properties']['kids']['items']);
    }

    public function test_metadata_is_emitted_only_when_set(): void
    {
        $bare = $this->sample()->toArray();
        $this->assertArrayNotHasKey('id', $bare);
        $this->assertArrayNotHasKey('version', $bare);
        $this->assertArrayNotHasKey('root', $bare);
        $this->assertArrayNotHasKey('componentGroups', $bare);
        $this->assertArrayNotHasKey('functions', $bare);

        $spec = $this->sample()->id('support')->version('1.2.0')->root('Card')->toArray();
        $this->assertSame(['id', 'version', 'root', 'schema', 'components'], array_keys($spec));
        $this->assertSame('support', $spec['id']);
        $this->assertSame('1.2.0', $spec['version']);
        $this->assertSame('Card', $spec['root']);
    }

    public function test_root_must_be_registered(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->sample()->root('Nope')->toArray();
    }

    public function test_groups(): void
    {
        $spec = $this->sample()->group('Layout', ['Card'], ['Use first'])->group('Inputs', ['Button'])->toArray();

        $this->assertSame([
            ['name' => 'Layout', 'components' => ['Card'], 'notes' => ['Use first']],
            ['name' => 'Inputs', 'components' => ['Button']],
        ], $spec['componentGroups']);
    }

    public function test_group_with_unknown_component_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->sample()->group('X', ['Ghost'])->toArray();
    }

    public function test_group_requires_name(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->sample()->group('', ['Card']);
    }

    public function test_reserved_component_names_throw(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->builder(['Query' => ['q' => 'string']])->toArray();
    }

    public function test_lowercase_component_names_throw(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->builder(['card' => ['q' => 'string']])->toArray();
    }

    public function test_custom_functions(): void
    {
        $spec = $this->sample()
            ->function('Percent', ['part' => 'int', 'total' => ['type' => 'int', 'description' => 'Denominator']], 'Format as a percentage', 'string')
            ->toArray();

        $fn = $spec['schema']['functions']['Percent'];
        $this->assertSame('Format as a percentage', $fn['description']);
        $this->assertSame(['part', 'total'], array_keys($fn['params']['properties']));
        $this->assertSame(['part', 'total'], $fn['params']['required']);
        $this->assertSame('Denominator', $fn['params']['properties']['total']['description']);
        $this->assertSame(['type' => 'string'], $fn['returns']);
        $this->assertSame('Percent(part: number, total: number) → string', $spec['functions']['Percent']['signature']);
        $this->assertSame('Format as a percentage', $spec['functions']['Percent']['description']);
    }

    public function test_custom_actions(): void
    {
        $spec = $this->sample()->action('CopyToClipboard', ['text' => 'string'], 'Copy text to the clipboard')->toArray();

        $this->assertSame('Copy text to the clipboard', $spec['schema']['actions']['CopyToClipboard']['description']);
        $this->assertArrayNotHasKey('returns', $spec['schema']['actions']['CopyToClipboard']);
        $this->assertSame('CopyToClipboard(text: string)', $spec['actions']['CopyToClipboard']['signature']);
    }

    public function test_custom_names_must_be_pascal_case(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->sample()->function('percent', []);
    }

    public function test_with_options_array(): void
    {
        $spec = $this->sample()->with([
            'id' => 'lib',
            'version' => '2.0.0',
            'root' => 'Card',
            'groups' => [['name' => 'G', 'components' => ['Button']]],
            'functions' => ['Up' => ['description' => 'Uppercase', 'params' => ['s' => 'string']]],
            'actions' => ['Ping' => ['params' => []]],
        ])->toArray();

        $this->assertSame('lib', $spec['id']);
        $this->assertSame('G', $spec['componentGroups'][0]['name']);
        $this->assertSame('Up(s: string) → string', $spec['functions']['Up']['signature']);
        $this->assertSame('Ping()', $spec['actions']['Ping']['signature']);
        $this->assertArrayNotHasKey('description', $spec['actions']['Ping']);
    }

    public function test_to_json_schema_returns_schema_only(): void
    {
        $builder = $this->sample();

        $this->assertSame($builder->toArray()['schema'], $builder->toJSONSchema());
    }

    public function test_to_json_round_trips_and_keeps_prop_order(): void
    {
        $decoded = json_decode($this->sample()->toJson(pretty: true), true);

        $this->assertSame(
            ['label', 'variant', 'count', 'ratio', 'on', 'tags', 'raw'],
            array_keys($decoded['schema']['$defs']['Button']['properties']),
        );
        $this->assertStringContainsString('#/$defs/Button', $this->sample()->toJson());
    }

    public function test_empty_registry_produces_valid_spec(): void
    {
        $json = $this->builder()->toJson();

        $this->assertSame('{"schema":{"properties":{},"$defs":{}},"components":{}}', $json);
    }
}
