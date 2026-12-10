<?php

namespace RMH\OpenUI\Tests\Feature;

use Illuminate\Filesystem\Filesystem;
use Orchestra\Testbench\TestCase;
use RMH\OpenUI\Contracts\OpenUIComponent;
use RMH\OpenUI\Facades\OpenUI;
use RMH\OpenUI\OpenUIServiceProvider;
use RMH\OpenUI\Support\SchemaExporter;

class LibrarySpecIntegrationTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [OpenUIServiceProvider::class];
    }

    protected function getPackageAliases($app): array
    {
        return ['OpenUI' => OpenUI::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('openui.components', [
            'Card' => ['_description' => 'A container', 'title' => ['type' => 'string', 'description' => 'Heading']],
        ]);
        $app['config']->set('openui.spec', ['id' => 'demo', 'version' => '1.0.0', 'root' => 'Card']);
    }

    protected function tearDown(): void
    {
        $fs = new Filesystem;
        $fs->delete(base_path('resources/js/openui.spec.json'));
        $fs->delete(base_path('custom/spec.json'));
        parent::tearDown();
    }

    public function test_facade_spec_uses_config_metadata(): void
    {
        $spec = OpenUI::spec();

        $this->assertSame('demo', $spec['id']);
        $this->assertSame('1.0.0', $spec['version']);
        $this->assertSame('Card', $spec['root']);
        $this->assertSame('Card(title: string)', $spec['components']['Card']['signature']);
        $this->assertSame('Heading', $spec['schema']['$defs']['Card']['properties']['title']['description']);
    }

    public function test_facade_spec_options_override_config(): void
    {
        $spec = OpenUI::spec(['id' => 'other', 'root' => null]);

        $this->assertSame('other', $spec['id']);
        $this->assertArrayNotHasKey('root', $spec);
    }

    public function test_spec_json(): void
    {
        $this->assertSame('demo', json_decode(OpenUI::specJson(), true)['id']);
    }

    public function test_runtime_component_with_description(): void
    {
        OpenUI::component('Badge', ['text' => 'string'], 'A small label');

        $this->assertSame('A small label', OpenUI::spec()['components']['Badge']['description']);
    }

    public function test_component_class_description_is_used(): void
    {
        OpenUI::register(new class implements OpenUIComponent
        {
            public function name(): string
            {
                return 'Alert';
            }

            public function props(): array
            {
                return ['msg' => ['type' => 'string', 'description' => 'Message']];
            }

            public function description(): string
            {
                return 'Shows an alert';
            }
        });

        $spec = OpenUI::spec();
        $this->assertSame('Shows an alert', $spec['components']['Alert']['description']);
        $this->assertSame('Message', $spec['schema']['$defs']['Alert']['properties']['msg']['description']);
    }

    public function test_export_command_writes_spec_to_default_path(): void
    {
        $this->artisan('openui:export', ['--format' => 'spec'])->assertSuccessful();

        $path = base_path('resources/js/openui.spec.json');
        $this->assertFileExists($path);
        $decoded = json_decode(file_get_contents($path), true);
        $this->assertSame('demo', $decoded['id']);
        $this->assertArrayHasKey('$defs', $decoded['schema']);
    }

    public function test_export_command_custom_path_and_force(): void
    {
        $path = base_path('custom/spec.json');
        $this->artisan('openui:export', ['--format' => 'spec', '--path' => $path])->assertSuccessful();
        $this->artisan('openui:export', ['--format' => 'spec', '--path' => $path])->assertFailed();
        $this->artisan('openui:export', ['--format' => 'spec', '--path' => $path, '--force' => true])->assertSuccessful();
    }

    public function test_existing_formats_unaffected_by_descriptions(): void
    {
        $this->assertSame(['Card' => ['title' => ['type' => 'string', 'required' => true, 'raw' => 'string']]], app(SchemaExporter::class)->toArray());
    }
}
