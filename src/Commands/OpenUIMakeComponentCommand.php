<?php

namespace RMH\OpenUI\Commands;

use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;

class OpenUIMakeComponentCommand extends Command
{
    protected $signature = 'openui:component {name : The component name (PascalCase)}
                            {--props= : Comma-separated prop definitions, e.g. title:string,desc:string?}';

    protected $description = 'Scaffold an OpenUI component definition class';

    public function __construct(protected Filesystem $files)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $name = $this->argument('name');

        if (! preg_match('/^[A-Z][A-Za-z0-9]+$/', $name)) {
            $this->error(
                "Component name [{$name}] must be PascalCase (e.g. MyComponent)."
            );

            return self::FAILURE;
        }

        $propsInput = $this->option('props') ?? '';

        $props = $this->parseProps($propsInput);
        $propsArray = $this->buildPropsArray($props);

        $path = app_path("Ai/OpenUI/Components/{$name}Component.php");

        if ($this->files->exists($path)) {
            $this->error("Component [{$name}] already exists.");

            return self::FAILURE;
        }

        $this->files->ensureDirectoryExists(dirname($path));
        $this->files->put($path, $this->buildStub($name, $propsArray));

        $this->info("OpenUI component [{$name}] created at [{$path}].");
        $this->line('');
        $this->line('  Register it in your AppServiceProvider:');
        $this->line("  <fg=yellow>OpenUI::component('{$name}', (new {$name}Component)->props());</>");
        $this->line('');
        $this->line('  Or register from config/openui.php -> components array.');

        return self::SUCCESS;
    }

    protected function parseProps(string $input): array
    {
        if (empty($input)) {
            return [];
        }

        return collect(explode(',', $input))
            ->mapWithKeys(function (string $def) {
                [$prop, $type] = array_pad(explode(':', trim($def), 2), 2, 'string');

                return [trim($prop) => trim($type)];
            })
            ->toArray();
    }

    protected function buildPropsArray(array $props): string
    {
        if (empty($props)) {
            return "            // 'title' => 'string',\n            // 'description' => 'string?',";
        }

        return collect($props)
            ->map(fn ($type, $prop) => "            '{$prop}' => '{$type}',")
            ->implode("\n");
    }

    protected function buildStub(string $name, string $propsArray): string
    {
        $stubPath = __DIR__.'/../../stubs/openui-component.stub';
        $stub = $this->files->get($stubPath);

        return str_replace(
            ['{{ name }}', '{{ props }}'],
            [$name, $propsArray],
            $stub
        );
    }
}
