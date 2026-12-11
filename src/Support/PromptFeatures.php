<?php

namespace RMH\OpenUI\Support;

/**
 * Resolves which OpenUI Lang features the generated prompt may teach.
 * The prompt MUST NOT teach features the client does not support (prompt spec 1.0, section 1).
 */
class PromptFeatures
{
    public const LATEST_SPEC = '1.1';

    public const DEFAULTS = [
        'state' => true,              // $variables, @Set, @Reset
        'expressions' => true,        // operators, ternaries, member access, indexing
        'builtin_functions' => true,  // @Count, @Filter, @Sort, @Sum, ...
        'actions' => true,            // @ToAssistant, @OpenUrl (+ @Set/@Reset/@Run when available)
        'queries' => false,           // Query / Mutation / @Run (opt-in, needs the client to wire tools)
        'edit_mode' => false,         // patch-only responses
        'inline_mode' => false,       // prose + fenced code
    ];

    /** @var array<string, bool> */
    protected array $flags;

    public function __construct(protected array $config = [])
    {
        $flags = array_merge(self::DEFAULTS, array_map('boolval', (array) ($config['features'] ?? [])));

        // Language 1.x features do not exist before spec 1.0.
        if ($this->specMajor() < 1) {
            foreach (['state', 'expressions', 'builtin_functions', 'actions', 'queries', 'edit_mode'] as $key) {
                $flags[$key] = false;
            }
        }

        // Dependencies: queries read $variables and need expressions; state values are expressions.
        if (! $flags['expressions']) {
            $flags['queries'] = false;
            $flags['builtin_functions'] = false;
        }

        $this->flags = $flags;
    }

    public function __get(string $name): bool
    {
        return $this->flags[$name] ?? false;
    }

    public function all(): array
    {
        return $this->flags;
    }

    public function specVersion(): string
    {
        $version = $this->config['spec_version'] ?? null;

        return is_string($version) && preg_match('/^\d+(\.\d+){0,2}$/', $version) ? $version : self::LATEST_SPEC;
    }

    protected function specMajor(): int
    {
        return (int) explode('.', $this->specVersion())[0];
    }
}
