<?php

namespace RMH\OpenUI\Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RMH\OpenUI\Support\ComponentRegistry;

class ComponentRegistryDescriptionsTest extends TestCase
{
    public function test_array_props_are_normalized_to_type_strings(): void
    {
        $r = (new ComponentRegistry)->register('Card', [
            '_description' => 'A card',
            'title' => ['type' => 'string', 'description' => 'The title'],
            'count' => 'int?',
        ]);

        $this->assertSame(['title' => 'string', 'count' => 'int?'], $r->get('Card'));
        $this->assertSame('A card', $r->description('Card'));
        $this->assertSame('The title', $r->propDescription('Card', 'title'));
        $this->assertNull($r->propDescription('Card', 'count'));
    }

    public function test_description_argument_wins_over_reserved_key(): void
    {
        $r = (new ComponentRegistry)->register('Card', ['_description' => 'old', 'a' => 'string'], 'new');

        $this->assertSame('new', $r->description('Card'));
    }

    public function test_legacy_definitions_are_unchanged(): void
    {
        $a = (new ComponentRegistry)->register('Card', ['title' => 'string']);
        $b = (new ComponentRegistry)->register('Card', ['title' => ['type' => 'string', 'description' => 'x']], 'desc');

        $this->assertSame($a->all(), $b->all());
        $this->assertSame($a->signature(), $b->signature());
        $this->assertNull($a->description('Card'));
    }

    public function test_reregistering_clears_old_descriptions(): void
    {
        $r = (new ComponentRegistry)->register('Card', ['_description' => 'x', 'a' => ['type' => 'string', 'description' => 'y']]);
        $r->register('Card', ['a' => 'string']);

        $this->assertNull($r->description('Card'));
        $this->assertNull($r->propDescription('Card', 'a'));
    }

    public function test_remove_and_reset_clear_descriptions(): void
    {
        $r = (new ComponentRegistry)->register('Card', ['_description' => 'x', 'a' => ['type' => 'string', 'description' => 'y']]);
        $r->remove('Card');
        $this->assertNull($r->description('Card'));
        $this->assertNull($r->propDescription('Card', 'a'));

        $r->register('Card', ['_description' => 'x'])->reset();
        $this->assertNull($r->description('Card'));
    }

    public function test_array_prop_requires_type(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new ComponentRegistry)->register('Card', ['a' => ['description' => 'no type']]);
    }

    public function test_array_prop_validates_type_string(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new ComponentRegistry)->register('Card', ['a' => ['type' => 'bogus']]);
    }

    public function test_non_string_descriptions_throw(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new ComponentRegistry)->register('Card', ['a' => ['type' => 'string', 'description' => ['x']]]);
    }
}
