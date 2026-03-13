<?php

namespace RMH\OpenUI\Tests\Unit;

use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository as CacheRepository;
use PHPUnit\Framework\TestCase;
use RMH\OpenUI\Contracts\OpenUIComponent;
use RMH\OpenUI\OpenUIManager;
use RMH\OpenUI\Support\ComponentRegistry;
use RMH\OpenUI\Support\SchemaExporter;
use RMH\OpenUI\Support\SystemPromptBuilder;

class OpenUIManagerTest extends TestCase
{
    private function makeManager(array $components = []): OpenUIManager
    {
        $registry = new ComponentRegistry;
        if (! empty($components)) {
            $registry->loadFromConfig($components);
        }

        $config = [
            'custom_system_prompt' => null,
            'design_system' => 'shadcn',
            'cache' => ['enabled' => false, 'ttl' => 3600],
            'examples' => [],
            'additional_rules' => [],
        ];

        $cache = new CacheRepository(new ArrayStore);
        $builder = new SystemPromptBuilder($registry, $config, $cache);
        $exporter = new SchemaExporter($registry);

        return new OpenUIManager($registry, $builder, $exporter);
    }

    // -----------------------------------------------------------------------
    // component()
    // -----------------------------------------------------------------------

    public function test_component_registers_into_registry(): void
    {
        $manager = $this->makeManager();
        $manager->component('Card', ['title' => 'string']);

        $this->assertTrue($manager->registry()->has('Card'));
    }

    public function test_component_is_fluent(): void
    {
        $manager = $this->makeManager();
        $result = $manager->component('Card', ['title' => 'string']);

        $this->assertSame($manager, $result);
    }

    // -----------------------------------------------------------------------
    // register()
    // -----------------------------------------------------------------------

    public function test_register_accepts_openui_component_instance(): void
    {
        $manager = $this->makeManager();

        $component = new class implements OpenUIComponent
        {
            public function name(): string
            {
                return 'Badge';
            }

            public function props(): array
            {
                return ['label' => 'string'];
            }
        };

        $manager->register($component);

        $this->assertTrue($manager->registry()->has('Badge'));
        $this->assertEquals(['label' => 'string'], $manager->registry()->get('Badge'));
    }

    public function test_register_is_fluent(): void
    {
        $manager = $this->makeManager();

        $component = new class implements OpenUIComponent
        {
            public function name(): string
            {
                return 'Badge';
            }

            public function props(): array
            {
                return ['label' => 'string'];
            }
        };

        $result = $manager->register($component);
        $this->assertSame($manager, $result);
    }

    // -----------------------------------------------------------------------
    // library()
    // -----------------------------------------------------------------------

    public function test_library_registers_multiple_components(): void
    {
        $manager = $this->makeManager();
        $manager->library([
            'Card' => ['title' => 'string'],
            'Table' => ['columns' => 'array', 'rows' => 'array'],
        ]);

        $this->assertTrue($manager->registry()->has('Card'));
        $this->assertTrue($manager->registry()->has('Table'));
    }

    // -----------------------------------------------------------------------
    // remove()
    // -----------------------------------------------------------------------

    public function test_remove_unregisters_component(): void
    {
        $manager = $this->makeManager(['Card' => ['title' => 'string']]);
        $manager->remove('Card');

        $this->assertFalse($manager->registry()->has('Card'));
    }

    public function test_remove_is_fluent(): void
    {
        $manager = $this->makeManager(['Card' => ['title' => 'string']]);
        $result = $manager->remove('Card');

        $this->assertSame($manager, $result);
    }

    public function test_remove_nonexistent_component_does_not_throw(): void
    {
        $manager = $this->makeManager();

        // Should not throw
        $manager->remove('Nonexistent');

        $this->assertTrue(true);
    }

    // -----------------------------------------------------------------------
    // reset()
    // -----------------------------------------------------------------------

    public function test_reset_clears_all_components(): void
    {
        $manager = $this->makeManager([
            'Card' => ['title' => 'string'],
            'Table' => ['columns' => 'array'],
        ]);

        $manager->reset();

        $this->assertTrue($manager->registry()->isEmpty());
    }

    public function test_reset_is_fluent(): void
    {
        $manager = $this->makeManager(['Card' => ['title' => 'string']]);
        $result = $manager->reset();

        $this->assertSame($manager, $result);
    }

    // -----------------------------------------------------------------------
    // systemPrompt()
    // -----------------------------------------------------------------------

    public function test_system_prompt_contains_registered_component(): void
    {
        $manager = $this->makeManager(['Card' => ['title' => 'string']]);
        $prompt = $manager->systemPrompt();

        $this->assertStringContainsString('Card', $prompt);
        $this->assertStringContainsString('OpenUI Lang', $prompt);
    }

    // -----------------------------------------------------------------------
    // flushCache()
    // -----------------------------------------------------------------------

    public function test_flush_cache_does_not_throw(): void
    {
        $manager = $this->makeManager(['Card' => ['title' => 'string']]);
        $manager->systemPrompt(); // populate cache
        $manager->flushCache();

        $this->assertTrue(true);
    }

    // -----------------------------------------------------------------------
    // registry() / builder()
    // -----------------------------------------------------------------------

    public function test_registry_returns_component_registry(): void
    {
        $manager = $this->makeManager();

        $this->assertInstanceOf(ComponentRegistry::class, $manager->registry());
    }

    public function test_builder_returns_system_prompt_builder(): void
    {
        $manager = $this->makeManager();

        $this->assertInstanceOf(SystemPromptBuilder::class, $manager->builder());
    }

    // -----------------------------------------------------------------------
    // exporter() / exportSchema()
    // -----------------------------------------------------------------------

    public function test_exporter_returns_schema_exporter(): void
    {
        $manager = $this->makeManager();

        $this->assertInstanceOf(SchemaExporter::class, $manager->exporter());
    }

    public function test_export_schema_returns_array(): void
    {
        $manager = $this->makeManager(['Card' => ['title' => 'string']]);
        $schema = $manager->exportSchema();

        $this->assertIsArray($schema);
        $this->assertArrayHasKey('Card', $schema);
    }
}
