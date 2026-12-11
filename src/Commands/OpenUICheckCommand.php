<?php

namespace RMH\OpenUI\Commands;

use Illuminate\Console\Command;
use RMH\OpenUI\Support\DriftChecker;

class OpenUICheckCommand extends Command
{
    protected $signature = 'openui:check
                            {--path= : Path of the committed frontend file (default: resources/js/openui.ts)}
                            {--format= : Format of the committed file: zod, ts, json (default: zod)}
                            {--types : Shorthand for --format=ts}';

    protected $description = 'Fail when the committed frontend export differs from the PHP component registry (CI drift detection)';

    public function handle(DriftChecker $checker): int
    {
        $format = $this->option('types') ? 'ts' : ($this->option('format') ?: 'zod');

        if (! in_array($format, ['zod', 'ts', 'json'], true)) {
            $this->error("Unknown format [{$format}]. Use zod, ts or json.");

            return self::FAILURE;
        }

        $result = $checker->check($this->option('path') ?: null, $format);

        if ($result['status'] === DriftChecker::MISSING) {
            $this->error("Frontend export not found at [{$result['path']}]. Run `php artisan openui:export`.");

            return self::FAILURE;
        }

        if ($result['status'] === DriftChecker::IN_SYNC) {
            $this->info("OpenUI frontend export is up to date [{$result['path']}].");

            return self::SUCCESS;
        }

        $this->error("OpenUI frontend export is out of date [{$result['path']}].");
        $this->line('');
        $this->line('  <fg=red>- in file only</>   <fg=green>+ generated from PHP only</>');

        foreach ($result['removed'] as $line) {
            $this->line('  <fg=red>- '.$line.'</>');
        }

        foreach ($result['added'] as $line) {
            $this->line('  <fg=green>+ '.$line.'</>');
        }

        $this->line('');
        $this->line('  Run `php artisan openui:export --force` and commit the result.');

        return self::FAILURE;
    }
}
