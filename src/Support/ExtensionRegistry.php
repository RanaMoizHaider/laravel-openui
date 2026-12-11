<?php

namespace RMH\OpenUI\Support;

use InvalidArgumentException;

/**
 * Holds custom functions (`@Percent(a, b)`) and custom actions (`@CopyToClipboard("x")`)
 * that the client registers in its OpenUI library. They are only described in the prompt;
 * the implementation lives in the frontend.
 */
class ExtensionRegistry
{
    /**
     * Names the language reserves (language spec 1.1, section 1.3).
     */
    public const RESERVED = [
        'Query', 'Mutation', 'Action',
        'Count', 'First', 'Last', 'Sum', 'Avg', 'Min', 'Max', 'Filter', 'Sort', 'Round', 'Abs', 'Floor', 'Ceil', 'Each',
        'Set', 'Reset', 'Run', 'ToAssistant', 'OpenUrl',
    ];

    /** @var array<string, array{params: array<string, string>, description: ?string, returns: ?string}> */
    protected array $functions = [];

    /** @var array<string, array{params: array<string, string>, description: ?string}> */
    protected array $actions = [];

    /**
     * @param  array<string, string>  $params  Ordered map of param name => type (a trailing "?" marks optional).
     */
    public function function(string $name, array $params = [], ?string $description = null, ?string $returns = null): static
    {
        $this->assertName($name, 'function');
        $this->functions[$name] = compact('params', 'description', 'returns');

        return $this;
    }

    /**
     * @param  array<string, string>  $params
     */
    public function action(string $name, array $params = [], ?string $description = null): static
    {
        $this->assertName($name, 'action');
        $this->actions[$name] = compact('params', 'description');

        return $this;
    }

    public function loadFromConfig(array $functions = [], array $actions = []): static
    {
        foreach ($functions as $name => $def) {
            $this->function($name, $def['params'] ?? [], $def['description'] ?? null, $def['returns'] ?? null);
        }

        foreach ($actions as $name => $def) {
            $this->action($name, $def['params'] ?? [], $def['description'] ?? null);
        }

        return $this;
    }

    public function functions(): array
    {
        return $this->functions;
    }

    public function actions(): array
    {
        return $this->actions;
    }

    public function reset(): static
    {
        $this->functions = [];
        $this->actions = [];

        return $this;
    }

    public function signature(): string
    {
        return md5(serialize([$this->functions, $this->actions]));
    }

    protected function assertName(string $name, string $kind): void
    {
        if (! preg_match('/^[A-Z][A-Za-z0-9_]*$/', $name)) {
            throw new InvalidArgumentException("OpenUI custom {$kind} name [{$name}] must start with an uppercase letter.");
        }

        if (in_array($name, self::RESERVED, true)) {
            throw new InvalidArgumentException("OpenUI custom {$kind} name [{$name}] is reserved by the language.");
        }
    }
}
