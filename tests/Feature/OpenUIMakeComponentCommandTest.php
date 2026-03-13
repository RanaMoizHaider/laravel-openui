<?php

namespace RMH\OpenUI\Tests\Feature;

use Illuminate\Filesystem\Filesystem;
use Orchestra\Testbench\TestCase;
use RMH\OpenUI\OpenUIServiceProvider;

class OpenUIMakeComponentCommandTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [OpenUIServiceProvider::class];
    }

    protected function setUp(): void
    {
        parent::setUp();

        // Always start clean so leftover files from previous runs don't cause failures
        $this->cleanupAiDirectory();
    }

    protected function tearDown(): void
    {
        $this->cleanupAiDirectory();

        parent::tearDown();
    }

    private function cleanupAiDirectory(): void
    {
        $aiDir = $this->app->path('Ai');

        if (is_dir($aiDir)) {
            (new Filesystem)->deleteDirectory($aiDir);
        }
    }

    private function componentPath(string $name): string
    {
        return $this->app->path("Ai/OpenUI/Components/{$name}Component.php");
    }

    // -----------------------------------------------------------------------
    // PascalCase validation
    // -----------------------------------------------------------------------

    public function test_rejects_lowercase_name(): void
    {
        $this->artisan('openui:component', ['name' => 'mycomponent'])
            ->assertFailed();
    }

    public function test_rejects_name_starting_with_lowercase(): void
    {
        $this->artisan('openui:component', ['name' => 'myComponent'])
            ->assertFailed();
    }

    public function test_rejects_single_character_name(): void
    {
        // Single char is not PascalCase (needs at least two chars to be meaningful)
        $this->artisan('openui:component', ['name' => 'A'])
            ->assertFailed();
    }

    // -----------------------------------------------------------------------
    // Successful generation
    // -----------------------------------------------------------------------

    public function test_creates_component_file(): void
    {
        $name = 'TestWidget';
        $expectedPath = $this->componentPath($name);

        $this->artisan('openui:component', [
            'name' => $name,
            '--props' => 'title:string,count:int?',
        ])->assertSuccessful();

        $this->assertFileExists($expectedPath);

        $contents = file_get_contents($expectedPath);

        $this->assertStringContainsString("class {$name}Component", $contents);
        $this->assertStringContainsString("'title' => 'string'", $contents);
        $this->assertStringContainsString("'count' => 'int?'", $contents);
        $this->assertStringContainsString("return '{$name}'", $contents);
    }

    public function test_generated_file_has_no_leading_whitespace(): void
    {
        $name = 'CleanOutput';
        $expectedPath = $this->componentPath($name);

        $this->artisan('openui:component', ['name' => $name])->assertSuccessful();

        $contents = file_get_contents($expectedPath);

        $this->assertStringStartsWith('<?php', $contents);
    }

    public function test_refuses_to_overwrite_existing_component(): void
    {
        $name = 'Duplicate';

        // First creation must succeed
        $this->artisan('openui:component', ['name' => $name])->assertSuccessful();

        // Second creation must fail
        $this->artisan('openui:component', ['name' => $name])->assertFailed();
    }

    // -----------------------------------------------------------------------
    // Props parsing
    // -----------------------------------------------------------------------

    public function test_no_props_generates_commented_placeholder(): void
    {
        $name = 'EmptyProps';
        $expectedPath = $this->componentPath($name);

        $this->artisan('openui:component', ['name' => $name])->assertSuccessful();

        $contents = file_get_contents($expectedPath);

        $this->assertStringContainsString("// 'title'", $contents);
    }
}
