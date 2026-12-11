<?php

namespace RMH\OpenUI\Commands;

use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use RMH\OpenUI\Support\LibrarySpecBuilder;
use RMH\OpenUI\Support\SchemaExporter;

class OpenUIExportCommand extends Command
{
    protected $signature = 'openui:export
                            {--path= : Output path (default: resources/js/openui.ts)}
                            {--format= : Output format: zod, ts, json, spec (default: zod)}
                            {--types : Export TypeScript types only (shorthand for --format=ts)}
                            {--force : Overwrite existing file}';

    protected $description = 'Export OpenUI component schema for frontend consumption';

    public function __construct(
        protected Filesystem $files,
        protected SchemaExporter $exporter,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $path = $this->resolvePath();
        $format = $this->resolveFormat();

        if ($this->files->exists($path) && ! $this->option('force')) {
            $this->error("File already exists at [{$path}]. Use --force to overwrite.");

            return self::FAILURE;
        }

        $content = $this->generateContent($format);

        $this->files->ensureDirectoryExists(dirname($path));
        $this->files->put($path, $content);

        $this->info("OpenUI schema exported to [{$path}].");

        if ($format === 'spec') {
            $this->line('');
            $this->line('  LibrarySpec (spec 1.0) written; pass it to @openuidev/react-lang or generateSystemPrompt().');

            return self::SUCCESS;
        }
        $this->line('');
        $this->line('  Import in your frontend:');
        $this->line("  <fg=yellow>import { openUISchema } from './openui';</>");

        if ($format === 'zod') {
            $this->line('');
            $this->line('  Use with @openuidev/react-lang:');
            $this->line('  <fg=yellow>import { createLibraryFromSchema } from \'@openuidev/react-lang\';</>');
        }

        return self::SUCCESS;
    }

    protected function resolvePath(): string
    {
        if ($this->option('path')) {
            return $this->option('path');
        }

        return base_path($this->resolveFormat() === 'spec' ? 'resources/js/openui.spec.json' : 'resources/js/openui.ts');
    }

    protected function resolveFormat(): string
    {
        if ($this->option('types')) {
            return 'ts';
        }

        return $this->option('format') ?? 'zod';
    }

    protected function generateContent(string $format): string
    {
        return match ($format) {
            'spec' => $this->laravel->make(LibrarySpecBuilder::class)->toJson(pretty: true)."\n",
            'json' => $this->exporter->toJson(pretty: true),
            'ts' => $this->exporter->toTypeScript(),
            'zod' => $this->exporter->toZod(),
            default => $this->exporter->toZod(),
        };
    }
}
