<?php

namespace RMH\OpenUI\Tests\Feature;

use Illuminate\Filesystem\Filesystem;
use Orchestra\Testbench\TestCase;
use RMH\OpenUI\OpenUIServiceProvider;
use RMH\OpenUI\Support\ComponentRegistry;
use RMH\OpenUI\Support\SystemPromptBuilder;

class OpenUIDoctorCommandTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [OpenUIServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('cache.default', 'array');
        $app['config']->set('openui.components', [
            'Card' => ['title' => 'string'],
            'Carousel' => ['cards' => 'Card[]'],
        ]);
    }

    protected function tearDown(): void
    {
        (new Filesystem)->deleteDirectory(base_path('resources/js'));

        parent::tearDown();
    }

    public function test_healthy_setup_passes_with_warning_for_missing_export(): void
    {
        $this->artisan('openui:doctor')
            ->expectsOutputToContain('2 component(s) registered')
            ->expectsOutputToContain('nested component references resolve')
            ->expectsOutputToContain('laravel/ai installed')
            ->expectsOutputToContain('tokens')
            ->expectsOutputToContain('Frontend export not found')
            ->assertSuccessful();
    }

    public function test_strict_turns_warnings_into_failures(): void
    {
        $this->artisan('openui:doctor --strict')->assertFailed();
    }

    public function test_fresh_export_passes_strict(): void
    {
        $this->artisan('openui:export')->assertSuccessful();

        $this->artisan('openui:doctor --strict')
            ->expectsOutputToContain('Frontend export is fresh')
            ->assertSuccessful();
    }

    public function test_stale_export_fails(): void
    {
        $this->artisan('openui:export')->assertSuccessful();
        file_put_contents(base_path('resources/js/openui.ts'), "// stale\n");

        $this->artisan('openui:doctor')
            ->expectsOutputToContain('Frontend export is stale')
            ->assertFailed();
    }

    public function test_empty_library_fails(): void
    {
        config(['openui.components' => []]);
        app()->forgetInstance(ComponentRegistry::class);

        $this->artisan('openui:doctor')
            ->expectsOutputToContain('Component library is empty')
            ->assertFailed();
    }

    public function test_unregistered_nested_reference_fails(): void
    {
        $registry = app(ComponentRegistry::class);
        $registry->register('Grid', ['cells' => 'Ghost[]?']);

        $this->artisan('openui:doctor')
            ->expectsOutputToContain('Grid.cells -> Ghost')
            ->assertFailed();
    }

    public function test_invalid_config_fails(): void
    {
        config(['openui.system_prompt_placement' => 'middle']);

        $this->artisan('openui:doctor')
            ->expectsOutputToContain('system_prompt_placement')
            ->assertFailed();
    }

    public function test_large_prompt_warns(): void
    {
        config(['openui.custom_system_prompt' => str_repeat('x', 20000)]);
        app()->forgetInstance(SystemPromptBuilder::class);

        $this->artisan('openui:doctor')
            ->expectsOutputToContain('Consider trimming')
            ->assertSuccessful();
    }
}
