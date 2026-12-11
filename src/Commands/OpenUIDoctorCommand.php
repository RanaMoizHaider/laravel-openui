<?php

namespace RMH\OpenUI\Commands;

use Composer\InstalledVersions;
use Illuminate\Console\Command;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use RMH\OpenUI\Middleware\InjectOpenUIPrompt;
use RMH\OpenUI\Support\ComponentRegistry;
use RMH\OpenUI\Support\DriftChecker;
use RMH\OpenUI\Support\SystemPromptBuilder;
use Throwable;

class OpenUIDoctorCommand extends Command
{
    protected $signature = 'openui:doctor
                            {--path= : Path of the frontend export to check (default: resources/js/openui.ts)}
                            {--format= : Format of the frontend export: zod, ts, json (default: zod)}
                            {--strict : Treat warnings as failures}';

    protected $description = 'Diagnose the OpenUI setup: config, components, cache, middleware, prompt size and frontend export';

    private const PRIMITIVES = ['string', 'int', 'float', 'bool', 'array'];

    private const PROMPT_TOKEN_WARN = 4000;

    private int $failures = 0;

    private int $warnings = 0;

    public function handle(): int
    {
        $this->line('<options=bold>OpenUI doctor</>');
        $this->line('');

        $registry = $this->laravel->make(ComponentRegistry::class);

        $this->checkConfig();
        $this->checkComponents($registry);
        $this->checkCache();
        $this->checkAiSdk();
        $this->checkMiddleware();
        $this->checkPromptSize();
        $this->checkFrontendExport();

        $this->line('');
        $failed = $this->failures > 0 || ($this->option('strict') && $this->warnings > 0);

        $summary = "{$this->failures} failure(s), {$this->warnings} warning(s).";
        $failed ? $this->error($summary) : $this->info($summary);

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    protected function ok(string $message): void
    {
        $this->line("  <fg=green>PASS</>  {$message}");
    }

    protected function caution(string $message): void
    {
        $this->warnings++;
        $this->line("  <fg=yellow>WARN</>  {$message}");
    }

    protected function problem(string $message): void
    {
        $this->failures++;
        $this->line("  <fg=red>FAIL</>  {$message}");
    }

    protected function checkConfig(): void
    {
        $config = config('openui');

        if (! is_array($config)) {
            $this->problem('Config [openui] is not loaded. Publish it with `php artisan vendor:publish --tag=openui`.');

            return;
        }

        $problems = false;

        if (! in_array($config['system_prompt_placement'] ?? 'append', ['append', 'prepend'], true)) {
            $this->problem("openui.system_prompt_placement must be 'append' or 'prepend'.");
            $problems = true;
        }

        $designSystem = $config['design_system'] ?? null;
        if (! is_string($designSystem) || $designSystem === '') {
            $this->problem('openui.design_system must be a non-empty string.');
            $problems = true;
        } elseif (! in_array($designSystem, ['shadcn', 'material', 'tailwind', 'custom'], true)) {
            $this->caution("openui.design_system [{$designSystem}] is not a built-in value (shadcn, material, tailwind, custom).");
            $problems = true;
        }

        $custom = $config['custom_system_prompt'] ?? null;
        if ($custom !== null && ! is_string($custom)) {
            $this->problem('openui.custom_system_prompt must be a string or null.');
            $problems = true;
        }

        $ttl = $config['cache']['ttl'] ?? 3600;
        if (! is_numeric($ttl) || (int) $ttl <= 0) {
            $this->problem('openui.cache.ttl must be a positive number of seconds.');
            $problems = true;
        }

        foreach ((array) ($config['allowed_agents'] ?? []) as $agent) {
            if (! is_string($agent) || ! class_exists($agent)) {
                $this->caution('openui.allowed_agents references a class that does not exist: '.(is_string($agent) ? $agent : gettype($agent)));
                $problems = true;
            }
        }

        if (! ($config['enabled'] ?? true)) {
            $this->caution('OpenUI is disabled (openui.enabled = false); no prompts will be injected.');
            $problems = true;
        }

        if (! $problems) {
            $this->ok('Config looks sane.');
        }
    }

    protected function checkComponents(ComponentRegistry $registry): void
    {
        if ($registry->isEmpty()) {
            $this->problem('Component library is empty. Define components in config/openui.php or via OpenUI::component().');

            return;
        }

        $this->ok(count($registry->all()).' component(s) registered: '.implode(', ', array_keys($registry->all())).'.');

        $missing = [];
        foreach ($registry->all() as $name => $props) {
            foreach ($props as $prop => $type) {
                $base = rtrim($type, '?');

                if (str_starts_with($base, 'enum:') || ! str_ends_with($base, '[]')) {
                    continue;
                }

                $inner = substr($base, 0, -2);
                if (! in_array($inner, self::PRIMITIVES, true) && ! $registry->has($inner)) {
                    $missing[] = "{$name}.{$prop} -> {$inner}";
                }
            }
        }

        if ($missing === []) {
            $this->ok('All nested component references resolve.');
        } else {
            foreach ($missing as $ref) {
                $this->problem("Nested component reference to unregistered component: {$ref}");
            }
        }
    }

    protected function checkCache(): void
    {
        if (! config('openui.cache.enabled', true)) {
            $this->ok('Prompt caching is disabled; cache store not required.');

            return;
        }

        $storeName = config('openui.cache.store');

        try {
            $store = $this->laravel->make(CacheFactory::class)->store($storeName);
            $key = 'openui:doctor:'.bin2hex(random_bytes(4));
            $store->put($key, 'ok', 10);
            $works = $store->get($key) === 'ok';
            $store->forget($key);
        } catch (Throwable $e) {
            $this->problem('Cache store ['.($storeName ?? 'default').'] failed: '.$e->getMessage());

            return;
        }

        $works
            ? $this->ok('Cache store ['.($storeName ?? 'default').'] works.')
            : $this->problem('Cache store ['.($storeName ?? 'default').'] did not return a written value.');
    }

    protected function checkAiSdk(): void
    {
        if (! class_exists(InstalledVersions::class) || ! InstalledVersions::isInstalled('laravel/ai')) {
            $this->problem('laravel/ai is not installed. Run `composer require laravel/ai`.');

            return;
        }

        $version = InstalledVersions::getPrettyVersion('laravel/ai') ?? 'unknown';
        $this->ok("laravel/ai installed ({$version}).");
    }

    protected function checkMiddleware(): void
    {
        if (! class_exists(InjectOpenUIPrompt::class)) {
            $this->problem('InjectOpenUIPrompt middleware class cannot be autoloaded.');

            return;
        }

        $this->ok('InjectOpenUIPrompt middleware is available'
            .'; register it with Ai::middleware([...]) or an agent\'s middleware() method.');
    }

    protected function checkPromptSize(): void
    {
        try {
            $prompt = $this->laravel->make(SystemPromptBuilder::class)->build();
        } catch (Throwable $e) {
            $this->problem('System prompt could not be built: '.$e->getMessage());

            return;
        }

        $tokens = (int) ceil(strlen($prompt) / 4);
        $message = "System prompt is ~{$tokens} tokens (".strlen($prompt).' chars / 4).';

        $tokens > self::PROMPT_TOKEN_WARN
            ? $this->caution($message.' Consider trimming components, examples or rules.')
            : $this->ok($message);
    }

    protected function checkFrontendExport(): void
    {
        $format = $this->option('format') ?: 'zod';
        $result = $this->laravel->make(DriftChecker::class)->check($this->option('path') ?: null, $format);

        match ($result['status']) {
            DriftChecker::IN_SYNC => $this->ok("Frontend export is fresh [{$result['path']}]."),
            DriftChecker::MISSING => $this->caution("Frontend export not found [{$result['path']}]. Run `php artisan openui:export`."),
            default => $this->problem("Frontend export is stale [{$result['path']}]. Run `php artisan openui:check` for details, then `openui:export --force`."),
        };
    }
}
