<?php

namespace RMH\OpenUI\Commands;

use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use RMH\OpenUI\Presets\PresetRepository;

class OpenUIInstallCommand extends Command
{
    protected $signature = 'openui:install
                            {--preset= : Component preset to enable (shadcn|none)}
                            {--controller : Scaffold a streaming controller and route}
                            {--frontend : Scaffold an Inertia/React page using <Renderer>}
                            {--all : Scaffold everything (controller + route + frontend)}
                            {--force : Overwrite existing files}';

    protected $description = 'Install OpenUI: publish config, pick a preset, and scaffold a streaming controller and React frontend';

    private const ROUTE_MARKER = '// openui:route';

    public function __construct(protected Filesystem $files)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $preset = $this->resolvePreset();

        if ($preset === null) {
            return self::FAILURE;
        }

        $this->publishConfig();
        $this->enablePreset($preset);

        $all = (bool) $this->option('all');
        $controller = $all || $this->option('controller')
            || ($this->input->isInteractive() && $this->confirm('Scaffold a streaming controller and route?', true));
        $frontend = $all || $this->option('frontend')
            || ($this->input->isInteractive() && $this->confirm('Scaffold an Inertia/React page using <Renderer>?', true));

        if ($controller) {
            $this->scaffoldController();
        }

        if ($frontend) {
            $this->scaffoldFrontend();
        }

        $this->line('');
        $this->info('OpenUI installed.');

        if ($frontend) {
            $this->line('  Install the frontend packages:');
            $this->line('  <fg=yellow>npm install @openuidev/react-lang @openuidev/react-ui zod</>');
        }

        return self::SUCCESS;
    }

    protected function resolvePreset(): ?string
    {
        $preset = $this->option('preset');

        if ($preset === null) {
            $choices = [...PresetRepository::names(), PresetRepository::NONE];
            $preset = $this->input->isInteractive()
                ? $this->choice('Which component preset?', $choices, PresetRepository::names()[0])
                : PresetRepository::names()[0];
        }

        if ($preset !== PresetRepository::NONE && ! PresetRepository::has($preset)) {
            $this->error("Unknown preset [{$preset}]. Available: ".implode(', ', [...PresetRepository::names(), PresetRepository::NONE]).'.');

            return null;
        }

        return $preset;
    }

    protected function publishConfig(): void
    {
        if ($this->files->exists(config_path('openui.php')) && ! $this->option('force')) {
            $this->line('  Config already published, skipping.');

            return;
        }

        $this->files->ensureDirectoryExists(config_path());
        $this->files->copy(__DIR__.'/../../config/openui.php', config_path('openui.php'));
        $this->info('Published config/openui.php');
    }

    protected function enablePreset(string $preset): void
    {
        $env = base_path('.env');

        if (! $this->files->exists($env)) {
            $this->line("  No .env found. Set OPENUI_PRESET={$preset} yourself.");

            return;
        }

        $contents = $this->files->get($env);

        if (preg_match('/^OPENUI_PRESET=/m', $contents)) {
            if (! $this->option('force')) {
                $this->line('  OPENUI_PRESET already set in .env, skipping.');

                return;
            }

            $contents = preg_replace('/^OPENUI_PRESET=.*$/m', "OPENUI_PRESET={$preset}", $contents);
        } else {
            $contents = rtrim($contents)."\nOPENUI_PRESET={$preset}\n";
        }

        $this->files->put($env, $contents);
        $this->info("Set OPENUI_PRESET={$preset} in .env");
    }

    protected function scaffoldController(): void
    {
        $path = app_path('Http/Controllers/OpenUIChatController.php');

        $this->writeStub($path, $this->stub('openui-controller.stub'));
        $this->registerRoute();
    }

    protected function registerRoute(): void
    {
        $routes = base_path('routes/web.php');

        if (! $this->files->exists($routes)) {
            $this->warn('routes/web.php not found. Add this yourself: '.$this->routeLine());

            return;
        }

        if (str_contains($this->files->get($routes), self::ROUTE_MARKER)) {
            $this->line('  Route already registered, skipping.');

            return;
        }

        $this->files->append($routes, "\n".$this->routeLine()."\n");
        $this->info('Registered POST /openui/chat in routes/web.php');
    }

    protected function routeLine(): string
    {
        return "Route::post('/openui/chat', \\App\\Http\\Controllers\\OpenUIChatController::class)->name('openui.chat'); ".self::ROUTE_MARKER;
    }

    protected function scaffoldFrontend(): void
    {
        $path = resource_path('js/pages/openui-chat.tsx');
        $contents = str_replace('{{ route }}', '/openui/chat', $this->stub('openui-chat.tsx.stub'));

        $this->writeStub($path, $contents);
        $this->line('  Render it from a route, e.g.:');
        $this->line("  <fg=yellow>Route::inertia('/openui', 'openui-chat');</>");
    }

    protected function writeStub(string $path, string $contents): void
    {
        if ($this->files->exists($path) && ! $this->option('force')) {
            $this->warn("[{$path}] already exists, skipping (use --force).");

            return;
        }

        $this->files->ensureDirectoryExists(dirname($path));
        $this->files->put($path, $contents);
        $this->info("Created {$path}");
    }

    protected function stub(string $name): string
    {
        return $this->files->get(__DIR__.'/../../stubs/'.$name);
    }
}
