<?php

namespace RMH\OpenUI\Commands;

use Illuminate\Console\Command;
use RMH\OpenUI\Support\OutputLinter;

class OpenUILintCommand extends Command
{
    protected $signature = 'openui:lint
                            {file? : File containing model output (reads STDIN when omitted)}
                            {--strict : Treat warnings as failures}
                            {--json : Output the result as JSON}';

    protected $description = 'Lint OpenUI Lang model output against the registered component library';

    public function handle(OutputLinter $linter): int
    {
        $file = $this->argument('file');

        if ($file !== null) {
            if (! is_file($file)) {
                $this->error("File [{$file}] does not exist.");

                return self::FAILURE;
            }
            $output = (string) file_get_contents($file);
        } else {
            $output = stream_isatty(STDIN) ? '' : (string) stream_get_contents(STDIN);
        }

        $result = $linter->lint($output);
        $strict = (bool) $this->option('strict');

        if ($this->option('json')) {
            $this->line(json_encode($result->toArray(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            return $result->passes($strict) ? self::SUCCESS : self::FAILURE;
        }

        foreach ($result->issues as $issue) {
            $text = (string) $issue;
            $issue->isError() ? $this->line("<fg=red>error</>   {$text}") : $this->line("<fg=yellow>warning</> {$text}");
        }

        if ($result->passes($strict)) {
            $this->info('OpenUI output is valid.'.($result->hasWarnings() ? ' ('.count($result->warnings()).' warning(s))' : ''));

            return self::SUCCESS;
        }

        $this->error(count($result->errors()).' error(s), '.count($result->warnings()).' warning(s).');

        return self::FAILURE;
    }
}
