<?php

namespace RMH\OpenUI\Tests\Feature;

use Illuminate\Filesystem\Filesystem;
use Orchestra\Testbench\TestCase;
use RMH\OpenUI\OpenUIServiceProvider;

class OpenUIInstallCommandTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [OpenUIServiceProvider::class];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->clean();
        (new Filesystem)->ensureDirectoryExists(base_path('routes'));
        file_put_contents(base_path('.env'), "APP_NAME=Test\n");
        file_put_contents(base_path('routes/web.php'), "<?php\n");
    }

    protected function tearDown(): void
    {
        $this->clean();
        parent::tearDown();
    }

    private function clean(): void
    {
        $fs = new Filesystem;
        $fs->delete([config_path('openui.php'), base_path('.env'), base_path('routes/web.php'), resource_path('js/pages/openui-chat.tsx')]);
        $fs->deleteDirectory(app_path('Http/Controllers'));
    }

    public function test_installs_everything(): void
    {
        $this->artisan('openui:install', ['--all' => true, '--preset' => 'shadcn'])->assertSuccessful();

        $this->assertFileExists(config_path('openui.php'));
        $this->assertStringContainsString('OPENUI_PRESET=shadcn', file_get_contents(base_path('.env')));
        $this->assertFileExists(app_path('Http/Controllers/OpenUIChatController.php'));
        $this->assertStringContainsString('openui.chat', file_get_contents(base_path('routes/web.php')));

        $page = file_get_contents(resource_path('js/pages/openui-chat.tsx'));
        $this->assertStringContainsString('<Renderer', $page);
        $this->assertStringContainsString('isStreaming={isStreaming}', $page);
        $this->assertStringContainsString("fetch('/openui/chat'", $page);
        $this->assertStringNotContainsString('{{', $page);
    }

    public function test_is_idempotent_and_does_not_duplicate_route(): void
    {
        $this->artisan('openui:install', ['--all' => true, '--preset' => 'shadcn'])->assertSuccessful();
        $this->artisan('openui:install', ['--all' => true, '--preset' => 'shadcn'])->assertSuccessful();

        $this->assertSame(1, substr_count(file_get_contents(base_path('routes/web.php')), 'openui:route'));
        $this->assertSame(1, substr_count(file_get_contents(base_path('.env')), 'OPENUI_PRESET'));
    }

    public function test_rejects_unknown_preset(): void
    {
        $this->artisan('openui:install', ['--preset' => 'nope'])->assertFailed();
    }

    public function test_without_flags_non_interactive_only_publishes_config(): void
    {
        $this->artisan('openui:install', ['--preset' => 'none', '--no-interaction' => true])->assertSuccessful();

        $this->assertFileExists(config_path('openui.php'));
        $this->assertFileDoesNotExist(app_path('Http/Controllers/OpenUIChatController.php'));
    }
}
