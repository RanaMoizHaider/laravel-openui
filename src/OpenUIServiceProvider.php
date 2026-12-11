<?php

namespace RMH\OpenUI;

use Illuminate\Support\ServiceProvider;
use RMH\OpenUI\Commands\OpenUICheckCommand;
use RMH\OpenUI\Commands\OpenUIDoctorCommand;
use RMH\OpenUI\Commands\OpenUIExportCommand;
use RMH\OpenUI\Commands\OpenUIInstallCommand;
use RMH\OpenUI\Commands\OpenUILintCommand;
use RMH\OpenUI\Commands\OpenUIMakeComponentCommand;
use RMH\OpenUI\Presets\PresetRepository;
use RMH\OpenUI\Support\ComponentRegistry;
use RMH\OpenUI\Support\ExtensionRegistry;
use RMH\OpenUI\Support\LibrarySpecBuilder;
use RMH\OpenUI\Support\OutputLinter;
use RMH\OpenUI\Support\SchemaExporter;
use RMH\OpenUI\Support\SystemPromptBuilder;

class OpenUIServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/openui.php', 'openui');

        $this->app->singleton(ComponentRegistry::class, function ($app) {
            $registry = new ComponentRegistry;
            // Preset first, so components declared in config can override it.
            $registry->registerMany(PresetRepository::components($app['config']->get('openui.preset')));
            $registry->loadFromConfig($app['config']->get('openui.components', []));

            return $registry;
        });

        $this->app->singleton(ExtensionRegistry::class, function ($app) {
            return (new ExtensionRegistry)->loadFromConfig(
                $app['config']->get('openui.functions', []),
                $app['config']->get('openui.actions', []),
            );
        });

        $this->app->singleton(SystemPromptBuilder::class, function ($app) {
            $config = $app['config']->get('openui');
            $cacheStore = $app['cache']->store($config['cache']['store'] ?? null);

            return new SystemPromptBuilder(
                $app->make(ComponentRegistry::class),
                $config,
                $cacheStore,
                $app->make(ExtensionRegistry::class),
            );
        });

        $this->app->singleton(SchemaExporter::class, function ($app) {
            return new SchemaExporter(
                $app->make(ComponentRegistry::class),
            );
        });

        $this->app->singleton(OutputLinter::class, function ($app) {
            return new OutputLinter(
                $app->make(ComponentRegistry::class),
                (array) $app['config']->get('openui.lint.functions', []),
            );
        });

        $this->app->bind(LibrarySpecBuilder::class, function ($app) {
            return (new LibrarySpecBuilder($app->make(ComponentRegistry::class)))
                ->with($app['config']->get('openui.spec', []));
        });

        $this->app->singleton(OpenUIManager::class, function ($app) {
            return new OpenUIManager(
                $app->make(ComponentRegistry::class),
                $app->make(SystemPromptBuilder::class),
                $app->make(SchemaExporter::class),
                $app->make(OutputLinter::class),
            );
        });

        $this->app->alias(OpenUIManager::class, 'openui');
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/openui.php' => config_path('openui.php'),
            ], 'openui');

            $this->publishes([
                __DIR__.'/../stubs' => base_path('stubs/openui'),
            ], 'openui-stubs');

            $this->commands([
                OpenUIMakeComponentCommand::class,
                OpenUIExportCommand::class,
                OpenUILintCommand::class,
                OpenUICheckCommand::class,
                OpenUIDoctorCommand::class,
                OpenUIInstallCommand::class,
            ]);
        }
    }
}
