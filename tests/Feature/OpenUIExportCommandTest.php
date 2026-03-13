<?php

namespace RMH\OpenUI\Tests\Feature;

use Illuminate\Filesystem\Filesystem;
use Orchestra\Testbench\TestCase;
use RMH\OpenUI\OpenUIServiceProvider;

class OpenUIExportCommandTest extends TestCase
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
        $this->cleanupExportFile();

        parent::tearDown();
    }

    private function cleanupExportFile(): void
    {
        $paths = [
            base_path('resources/js/openui.ts'),
            base_path('resources/js/openui.json'),
        ];

        $fs = new Filesystem;
        foreach ($paths as $path) {
            if (file_exists($path)) {
                $fs->delete($path);
            }
        }

        $dir = base_path('resources/js');
        if (is_dir($dir) && $fs->isEmptyDirectory($dir)) {
            rmdir($dir);
        }
    }

    // -----------------------------------------------------------------------
    // Default export (Zod)
    // -----------------------------------------------------------------------

    public function test_exports_zod_schema_by_default(): void
    {
        $this->artisan('openui:export')
            ->assertSuccessful();

        $path = base_path('resources/js/openui.ts');
        $this->assertFileExists($path);

        $content = file_get_contents($path);
        $this->assertStringContainsString("import { z } from 'zod'", $content);
        $this->assertStringContainsString('CardSchema', $content);
    }

    public function test_export_refuses_to_overwrite_without_force(): void
    {
        $this->artisan('openui:export')->assertSuccessful();
        $this->artisan('openui:export')->assertFailed();
    }

    public function test_export_overwrites_with_force(): void
    {
        $this->artisan('openui:export')->assertSuccessful();
        $this->artisan('openui:export --force')->assertSuccessful();
    }

    // -----------------------------------------------------------------------
    // Format options
    // -----------------------------------------------------------------------

    public function test_exports_types_only_with_types_flag(): void
    {
        $path = base_path('resources/js/openui.ts');

        $this->artisan('openui:export --types --force')
            ->assertSuccessful();

        $content = file_get_contents($path);
        $this->assertStringNotContainsString("import { z } from 'zod'", $content);
        $this->assertStringContainsString('export const openUIComponents', $content);
    }

    public function test_exports_json_format(): void
    {
        $path = base_path('resources/js/openui.json');

        $this->artisan('openui:export --format=json --path='.$path.' --force')
            ->assertSuccessful();

        $this->assertFileExists($path);
        $content = file_get_contents($path);
        $this->assertJson($content);
    }

    // -----------------------------------------------------------------------
    // Custom path
    // -----------------------------------------------------------------------

    public function test_exports_to_custom_path(): void
    {
        $path = base_path('frontend/src/schema.ts');

        $this->artisan('openui:export --path='.$path)
            ->assertSuccessful();

        $this->assertFileExists($path);

        (new Filesystem)->deleteDirectory(base_path('frontend'));
    }
}
