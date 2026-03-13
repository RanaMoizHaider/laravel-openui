<?php

namespace RMH\OpenUI\Tests\Unit;

use RMH\OpenUI\Support\ComponentRegistry;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class ComponentRegistryTest extends TestCase
{
    public function test_registers_component(): void
    {
        $registry = new ComponentRegistry;
        $registry->register('Card', ['title' => 'string']);

        $this->assertTrue($registry->has('Card'));
        $this->assertEquals(['title' => 'string'], $registry->get('Card'));
    }

    public function test_loads_from_config_array(): void
    {
        $registry = new ComponentRegistry;
        $registry->loadFromConfig([
            'Card'  => ['title' => 'string'],
            'Table' => ['columns' => 'array'],
        ]);

        $this->assertCount(2, $registry->all());
    }

    public function test_throws_on_unknown_component(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new ComponentRegistry)->get('Nonexistent');
    }

    public function test_signature_changes_when_components_change(): void
    {
        $registry = new ComponentRegistry;
        $registry->register('Card', ['title' => 'string']);
        $sig1 = $registry->signature();

        $registry->register('Table', ['rows' => 'array']);
        $sig2 = $registry->signature();

        $this->assertNotEquals($sig1, $sig2);
    }
}
