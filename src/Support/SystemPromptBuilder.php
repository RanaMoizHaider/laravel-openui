<?php

namespace RMH\OpenUI\Support;

use Illuminate\Contracts\Cache\Repository as CacheRepository;

class SystemPromptBuilder
{
    public function __construct(
        protected ComponentRegistry $registry,
        protected array $config,
        protected CacheRepository $cache,
        protected ?ExtensionRegistry $extensions = null,
    ) {
        $this->extensions ??= (new ExtensionRegistry)->loadFromConfig(
            $config['functions'] ?? [],
            $config['actions'] ?? [],
        );
    }

    public function extensions(): ExtensionRegistry
    {
        return $this->extensions;
    }

    public function build(): string
    {
        if ($override = $this->config['custom_system_prompt'] ?? null) {
            return $override;
        }

        if ($this->config['cache']['enabled'] ?? true) {
            return $this->cache->remember(
                $this->cacheKey(),
                $this->config['cache']['ttl'] ?? 3600,
                fn () => $this->generate(),
            );
        }

        return $this->generate();
    }

    public function flush(): void
    {
        $this->cache->forget($this->cacheKey());
    }

    protected function generate(): string
    {
        $features = $this->features();
        $root = $this->rootComponent();
        $designSystem = $this->config['design_system'] ?? 'shadcn';

        $parts = [
            $this->buildIntro($features),
            $this->buildSyntaxSection($features, $root),
            $this->buildRootSection($root),
            "## Available Components ({$designSystem})\n\n".$this->buildComponentBlock(),
        ];

        $functions = $this->buildFunctionsSection($features);
        if ($functions !== '') {
            $parts[] = $functions;
        }

        if ($features->queries) {
            $parts[] = $this->buildQuerySection();
            $parts[] = $this->buildMutationSection();
        }

        $actions = $this->buildActionsSection($features);
        if ($actions !== '') {
            $parts[] = $actions;
        }

        if ($features->queries) {
            $tools = $this->buildToolsSection();
            if ($tools !== '') {
                $parts[] = $tools;
            }
        }

        $parts[] = $this->buildStreamingSection($features, $root);
        $parts[] = "## Example\n\n".$this->buildExampleBlock();

        if ($features->edit_mode) {
            $parts[] = $this->buildEditModeSection();
        }

        if ($features->inline_mode) {
            $parts[] = $this->buildInlineModeSection($root);
        }

        $rules = $this->buildAdditionalRulesBlock();
        if ($rules !== '') {
            $parts[] = "## Additional Rules\n\n{$rules}";
        }

        return implode("\n\n", $parts);
    }

    protected function features(): PromptFeatures
    {
        return new PromptFeatures($this->config);
    }

    /**
     * Name of the root component (the component the `root` statement must produce).
     */
    protected function rootComponent(): string
    {
        $root = $this->config['root_component'] ?? null;

        return is_string($root) && preg_match('/^[A-Z][A-Za-z0-9_]*$/', $root) ? $root : 'Stack';
    }

    protected function buildIntro(PromptFeatures $features): string
    {
        $spec = $features->specVersion();

        $intro = "You can respond using OpenUI Lang (spec {$spec}) to render rich UI components. Use it when the user's request benefits from structured visual output.";

        if (! $features->inline_mode) {
            $intro .= ' OpenUI Lang code may be wrapped in a markdown code fence.';
        }

        return $intro;
    }

    protected function buildSyntaxSection(PromptFeatures $features, string $root): string
    {
        $lines = [
            '1. Each statement is on its own line: `identifier = Expression`',
            "2. `root` is the entry point. Define `root = {$root}(...)`",
            '3. Expressions are: strings ("..."), numbers, booleans (true/false), null, arrays ([...]), objects ({...}), or component calls `TypeName(arg1, arg2, ...)`',
            '4. Arguments are POSITIONAL: they map to props in the order given in the component list below. Optional arguments can be omitted from the end; pass `null` to skip one in the middle. Colon syntax (`prop: value`) is not supported.',
            '5. Use references for readability: define `name = ...` on one line, then use `name` elsewhere. A reference may be used before it is defined.',
            '6. Statements that `root` cannot reach are not rendered, so reference every statement from its parent.',
            '7. Strings use double quotes with backslash escaping.',
        ];

        $n = 8;

        if ($features->state) {
            $lines[] = "{$n}. Declare mutable state with `\$name = defaultValue`. Props marked `\$binding<type>` read and write it two-way. An undeclared `\$name` is created with the default `null`.";
            $n++;
        }

        if ($features->expressions) {
            $lines[] = "{$n}. Expressions are supported: member access `a.field` (on arrays it plucks that field from every element), indexing `arr[0]`, arithmetic `+ - * / %` (`+` joins strings when either side is a string), comparison `== != > < >= <=`, logic `&& || !`, ternary `cond ? a : b`, and grouping `(a + b) * c`.";
            $n++;
        }

        $body = implode("\n", $lines);

        return "## OpenUI Lang Syntax\n\nOpenUI Lang is a line-oriented assignment language.\n\n{$body}";
    }

    protected function buildRootSection(string $root): string
    {
        $example = $root === 'Stack' ? 'root = Stack([child1, child2])' : "root = {$root}(...)";

        return "## Root Component\n\nThe root component is `{$root}`. The `root` statement is the entry point and writing it first lets the UI shell appear immediately while streaming.\n\n```\n{$example}\n```";
    }

    protected function buildFunctionsSection(PromptFeatures $features): string
    {
        $custom = $this->extensions->functions();

        if (! $features->builtin_functions && $custom === []) {
            return '';
        }

        $lines = [];

        if ($features->builtin_functions) {
            foreach (BuiltinCatalog::FUNCTIONS as $signature => $description) {
                $lines[] = "@{$signature} — {$description}";
            }
        }

        foreach ($custom as $name => $def) {
            $lines[] = $this->formatExtension($name, $def, true);
        }

        $intro = $features->builtin_functions
            ? "Functions are prefixed with `@` to distinguish them from components. Only the functions listed here exist.\nUse them on data instead of hardcoding computed values."
            : 'Functions are prefixed with `@` to distinguish them from components. Only the functions listed here exist.';

        $body = implode("\n", $lines);
        $section = "## Functions\n\n{$intro}\n\n{$body}";

        if ($features->builtin_functions) {
            $section .= "\n\nBuilt-ins compose: `@Count(@Filter(rows, \"status\", \"==\", \"open\"))`, `@Round(@Avg(rows.score), 1)`.\n"
                ."Array pluck: `rows.amount` extracts a field from every row, for use with `@Sum`, `@Avg`, charts, or tables.\n"
                .'The `@Each` loop variable exists only inside the template, so inline the template: `list = @Each(rows, "t", Item(t.name))`.';
        }

        return $section;
    }

    protected function buildQuerySection(): string
    {
        return <<<'TEXT'
        ## Query — Live Data Fetching

        ```
        metrics = Query("tool_name", {arg1: value, arg2: $variable}, {defaultField: 0, rows: []}, refreshSeconds?)
        ```

        - First argument: tool name. Second: arguments object. Third: default data shown until the result arrives. Fourth (optional): refresh interval in seconds.
        - The query runs when the response has finished streaming and runs again when a `$variable` in its arguments changes.
        - Read results with dot access: `metrics.total`, `metrics.rows.name`.
        - Name queries with a plain identifier (`metrics = Query(...)`), not a `$name`.
        - Re-fetch with `@Run(metrics)`.
        TEXT;
    }

    protected function buildMutationSection(): string
    {
        return <<<'TEXT'
        ## Mutation — Write Operations

        ```
        result = Mutation("tool_name", {arg1: $variable, arg2: "value"})
        ```

        - A mutation never runs on load. It runs only when `@Run(result)` is triggered by an action.
        - Its arguments are evaluated with the current state when it runs.
        - `result.status` is `"idle"`, `"loading"`, `"success"`, or `"error"`. `result.data` holds the response, `result.error` the message.
        - Name mutations with a plain identifier, not a `$name`.
        TEXT;
    }

    protected function buildActionsSection(PromptFeatures $features): string
    {
        $custom = $this->extensions->actions();

        if (! $features->actions && $custom === []) {
            return '';
        }

        $steps = [];

        if ($features->actions) {
            foreach (BuiltinCatalog::ACTIONS as $name => [$signature, $description, $needs]) {
                if ($needs === 'queries' && ! $features->queries) {
                    continue;
                }
                if ($needs === 'state' && ! $features->state) {
                    continue;
                }
                $steps[] = "- @{$signature} — {$description}";
            }
        }

        foreach ($custom as $name => $def) {
            $steps[] = '- '.$this->formatExtension($name, $def, false);
        }

        $list = implode("\n", $steps);

        $section = "## Actions\n\nAn action wires a component (such as a button) to behavior. Pass one `@` step directly, e.g. `Button(\"Ask\", @ToAssistant(\"Tell me more\"))`, or several in `Action([...])`, which run in order.\n\nAvailable steps:\n{$list}";

        if ($features->actions && $features->state) {
            $section .= "\n\nExample:\n```\n\$name = \"\"\nsave = Button(\"Save\", Action([@Set(\$saved, true), @ToAssistant(\"Saved\")]))\n```";
        }

        return $section;
    }

    /**
     * @param  array{params: array<string, string>, description: ?string, returns?: ?string}  $def
     */
    protected function formatExtension(string $name, array $def, bool $withReturns): string
    {
        $params = collect($def['params'])
            ->map(function (string $type, string $param) {
                $optional = str_ends_with($type, '?');

                return $param.($optional ? '?' : '').': '.rtrim($type, '?');
            })
            ->implode(', ');

        $line = "@{$name}({$params})";

        if ($withReturns && ! empty($def['returns'])) {
            $line .= " → {$def['returns']}";
        }

        if (! empty($def['description'])) {
            $line .= " — {$def['description']}";
        }

        return $line;
    }

    protected function buildToolsSection(): string
    {
        $tools = $this->config['tools'] ?? [];

        if (empty($tools)) {
            return '';
        }

        $lines = [];

        foreach ($tools as $key => $tool) {
            if (is_string($tool)) {
                $lines[] = "- {$tool}";

                continue;
            }

            $name = is_string($key) ? $key : ($tool['name'] ?? null);
            if ($name === null) {
                continue;
            }

            $args = collect($tool['params'] ?? [])
                ->map(fn (string $type, string $param) => $param.(str_ends_with($type, '?') ? '?' : '').': '.rtrim($type, '?'))
                ->implode(', ');

            $line = "- {$name}({$args})";
            if (! empty($tool['description'])) {
                $line .= " — {$tool['description']}";
            }
            $lines[] = $line;
        }

        $body = implode("\n", $lines);

        return "## Available Tools\n\nUse these with `Query()` for reads or `Mutation()` for writes. Use only the tools listed here.\n\n{$body}";
    }

    protected function buildStreamingSection(PromptFeatures $features, string $root): string
    {
        $steps = ["`root = {$root}(...)` first, so the UI shell appears immediately"];

        if ($features->state) {
            $steps[] = '`$variable` declarations';
        }
        if ($features->queries) {
            $steps[] = 'Query statements';
        }
        $steps[] = 'component definitions';
        $steps[] = 'leaf data last';

        $ordered = collect($steps)->map(fn (string $s, int $i) => ($i + 1).". {$s}")->implode("\n");

        return "## Hoisting & Streaming\n\nA reference can be used before it is defined. The output is re-parsed on every chunk, so structure appears first and data fills in. A suggested statement order:\n{$ordered}";
    }

    protected function buildEditModeSection(): string
    {
        return <<<'TEXT'
        ## Edit Mode

        The runtime merges your response into the current program by statement name: the same name replaces, a new name is appended.
        Output only the statements that changed or are new. Reuse existing statement names exactly.
        To remove a component, re-declare its parent without it.
        TEXT;
    }

    protected function buildInlineModeSection(string $root): string
    {
        return <<<TEXT
        ## Inline Mode

        You can answer in two ways:
        - To create or change the UI, put OpenUI Lang inside a ```openui-lang fenced block, with optional prose before or after it.
        - To answer a question, reply with plain text only and no code.
        The parser extracts the program from the fences. Example:

        ```openui-lang
        root = {$root}(...)
        ```
        TEXT;
    }

    protected function buildComponentBlock(): string
    {
        $components = $this->registry->all();

        $lines = [];

        // Back-compat: the default root is Stack; describe it when the app has not registered its own.
        if ($this->rootComponent() === 'Stack' && ! isset($components['Stack'])) {
            $lines[] = 'Stack(children: ComponentRef[]) — Vertical layout container.';
        }

        foreach ($components as $name => $props) {
            $lines[] = $this->formatComponent($name, $props);
        }

        return implode("\n", $lines);
    }

    protected function formatComponent(string $name, array $props): string
    {
        $args = collect($props)
            ->map(function (string $type, string $prop) {
                $required = ! str_ends_with($type, '?');
                $cleanType = rtrim($type, '?');
                $flag = $required ? '' : '?';

                return "{$prop}{$flag}: {$cleanType}";
            })
            ->implode(', ');

        return "{$name}({$args})";
    }

    /**
     * Build additional rules lines from config, if any.
     * Returns an empty string when no additional rules are configured.
     */
    protected function buildAdditionalRulesBlock(): string
    {
        $rules = $this->config['additional_rules'] ?? [];

        if (empty($rules)) {
            return '';
        }

        $lines = array_map(fn (string $rule) => "- {$rule}", $rules);

        return implode("\n", $lines);
    }

    /**
     * Build the example block from config examples or fall back to a generic default.
     */
    protected function buildExampleBlock(): string
    {
        $examples = $this->config['examples'] ?? [];

        if (! empty($examples)) {
            return collect($examples)
                ->map(function (array $example): string {
                    $user = $example['user'] ?? '';
                    $assistant = $example['assistant'] ?? '';

                    return "User asks: \"{$user}\"\n\n{$assistant}";
                })
                ->implode("\n\n---\n\n");
        }

        return str_replace('root = Stack(', 'root = '.$this->rootComponent().'(', $this->buildFallbackExample());
    }

    /**
     * Generic fallback example used when no examples are defined in config.
     * Uses whichever components are registered, choosing the most illustrative one.
     */
    protected function buildFallbackExample(): string
    {
        $components = array_keys($this->registry->all());

        return match (true) {
            in_array('Carousel', $components) && in_array('Card', $components) => <<<'EXAMPLE'
            User asks: "Show me some hotel options."

            Sure, here are some options:

            root = Stack([carousel])
            carousel = Carousel([c1, c2, c3])
            c1 = Card("Ocean View Suite", "Stunning sea views and private balcony.", "https://example.com/ocean.jpg", "Book Now")
            c2 = Card("City Centre Hotel", "Steps from downtown attractions.", null, "View Details")
            c3 = Card("Mountain Retreat", "Peaceful escape in the highlands.", "https://example.com/mountain.jpg", "Explore")
            EXAMPLE,

            in_array('Stat', $components) => <<<'EXAMPLE'
            User asks: "Show me our key metrics."

            Here are the current stats:

            root = Stack([s1, s2, s3])
            s1 = Stat("Revenue", "$1.2M", "up", "+12%")
            s2 = Stat("Users", "45,000", "up", "+8%")
            s3 = Stat("Churn Rate", "2.1%", "down", "-0.3%")
            EXAMPLE,

            default => <<<'EXAMPLE'
            User asks: "Show me a list of items."

            root = Stack([list1])
            list1 = List(["Item one", "Item two", "Item three"], false)
            EXAMPLE,
        };
    }

    protected function cacheKey(): string
    {
        $config = $this->config;
        unset($config['cache'], $config['allowed_agents'], $config['custom_system_prompt'], $config['components']);

        return 'openui_system_prompt_'.md5($this->registry->signature().$this->extensions->signature().serialize($config));
    }
}
