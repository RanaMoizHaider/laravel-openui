<?php

namespace RMH\OpenUI\Tests\Unit;

use InvalidArgumentException;
use Orchestra\Testbench\TestCase;
use RMH\OpenUI\Facades\OpenUI;
use RMH\OpenUI\OpenUIServiceProvider;
use RMH\OpenUI\Presets\PresetRepository;
use RMH\OpenUI\Presets\ShadcnPreset;
use RMH\OpenUI\Support\ComponentRegistry;

class PresetTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [OpenUIServiceProvider::class];
    }

    public function test_shadcn_preset_is_valid_and_has_expected_components(): void
    {
        $registry = (new ComponentRegistry)->registerMany(ShadcnPreset::components());

        foreach (['Stack', 'Card', 'Carousel', 'Table', 'Tabs', 'Callout', 'Stat', 'BarChart', 'PieChart', 'Button', 'Buttons', 'Form', 'FormControl', 'Input'] as $name) {
            $this->assertTrue($registry->has($name), "Missing {$name}");
        }
    }

    public function test_use_preset_registers_components_and_appears_in_prompt(): void
    {
        OpenUI::reset();
        OpenUI::usePreset('shadcn');

        $this->assertTrue(OpenUI::registry()->has('Carousel'));
        $this->assertStringContainsString('Callout', OpenUI::systemPrompt());
    }

    public function test_use_preset_none_is_a_no_op(): void
    {
        OpenUI::reset();
        OpenUI::usePreset('none');

        $this->assertTrue(OpenUI::registry()->isEmpty());
    }

    public function test_unknown_preset_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);

        OpenUI::usePreset('bootstrap');
    }

    public function test_repository_lists_names(): void
    {
        $this->assertSame(['shadcn'], PresetRepository::names());
    }

    public function test_config_preset_is_loaded_and_config_components_override_it(): void
    {
        $this->app['config']->set('openui.preset', 'shadcn');
        $this->app['config']->set('openui.components', ['Stat' => ['label' => 'string']]);
        $this->app->forgetInstance(ComponentRegistry::class);

        $registry = $this->app->make(ComponentRegistry::class);

        $this->assertTrue($registry->has('Table'));
        $this->assertSame(['label' => 'string'], $registry->get('Stat'));
    }

    public function test_default_preset_is_none(): void
    {
        $this->assertSame('none', config('openui.preset'));
    }
}
