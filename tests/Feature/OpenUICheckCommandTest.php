<?php

namespace RMH\OpenUI\Tests\Feature;

use Illuminate\Filesystem\Filesystem;
use Orchestra\Testbench\TestCase;
use RMH\OpenUI\OpenUIServiceProvider;
use RMH\OpenUI\Support\ComponentRegistry;
use RMH\OpenUI\Support\DriftChecker;
use RMH\OpenUI\Support\SchemaExporter;

class OpenUICheckCommandTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [OpenUIServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('openui.components', [
            'Card' => ['title' => 'string', 'count' => 'int?'],
        ]);
    }

    protected function tearDown(): void
    {
        $fs = new Filesystem;
        $fs->deleteDirectory(base_path('resources/js'));

        parent::tearDown();
    }

    public function test_fails_when_export_missing(): void
    {
        $this->artisan('openui:check')->assertFailed();
    }

    public function test_passes_when_export_is_fresh_despite_timestamp(): void
    {
        $this->artisan('openui:export')->assertSuccessful();

        $path = base_path('resources/js/openui.ts');
        file_put_contents($path, preg_replace('/on \d{4}-\d\d-\d\d \d\d:\d\d:\d\d/', 'on 2000-01-01 00:00:00', file_get_contents($path)));

        $this->artisan('openui:check')->assertSuccessful();
    }

    public function test_fails_and_summarises_drift(): void
    {
        $this->artisan('openui:export')->assertSuccessful();

        config(['openui.components' => [
            'Card' => ['title' => 'string', 'count' => 'int?'],
            'Badge' => ['label' => 'string'],
        ]]);
        app()->forgetInstance(ComponentRegistry::class);
        app()->forgetInstance(SchemaExporter::class);
        app()->forgetInstance(DriftChecker::class);

        $this->artisan('openui:check')
            ->expectsOutputToContain('out of date')
            ->expectsOutputToContain('BadgeSchema')
            ->assertFailed();
    }

    public function test_supports_json_format_and_custom_path(): void
    {
        $path = base_path('resources/js/openui.json');

        $this->artisan('openui:export --format=json --path='.$path)->assertSuccessful();
        $this->artisan('openui:check --format=json --path='.$path)->assertSuccessful();
        $this->artisan('openui:check --path='.$path)->assertFailed();
    }

    public function test_rejects_unknown_format(): void
    {
        $this->artisan('openui:check --format=nope')->assertFailed();
    }
}
