<?php

namespace RMH\OpenUI\Support;

use Illuminate\Contracts\Cache\Repository as CacheRepository;

class SystemPromptBuilder
{
    public function __construct(
        protected ComponentRegistry $registry,
        protected array $config,
        protected CacheRepository $cache,
    ) {}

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
        $designSystem = $this->config['design_system'] ?? 'shadcn';
        $componentBlock = $this->buildComponentBlock();
        $additionalRulesBlock = $this->buildAdditionalRulesBlock();
        $exampleBlock = $this->buildExampleBlock();

        $additionalRulesSection = $additionalRulesBlock !== ''
            ? "\n{$additionalRulesBlock}"
            : '';

        return <<<PROMPT
        You can respond using OpenUI Lang to render rich UI components. Use it when the user's request benefits from structured visual output.

        ## OpenUI Lang Syntax

        OpenUI Lang is a line-oriented assignment language. Every statement is: `identifier = Expression`

        Rules:
        - The FIRST statement MUST be: `root = Stack([ref1, ref2, ...])`
        - Each subsequent line defines a component: `ref = ComponentName(arg1, arg2, ...)`
        - Arguments are POSITIONAL — they map to props in the order defined in the schema below.
        - Strings use double quotes: `"text"`
        - Arrays use square brackets: `[item1, item2]`
        - Booleans: `true` or `false`
        - Null / omit optional args by passing `null` or nothing at end
        - References can be defined AFTER they are first used (forward references are OK)
        - NEVER use XML/HTML tags. NEVER use JSON. ONLY use the assignment syntax above.
        - NEVER invent component names. Only use components listed below.
        - You MAY write a brief plain-text introduction BEFORE the OpenUI Lang block, but the block itself must be pure OpenUI Lang with no extra prose mixed in.{$additionalRulesSection}

        ## Root Component

        The root component is always `Stack`. It is a vertical container that takes an array of child references.

        ```
        root = Stack([child1, child2])
        ```

        ## Available Components ({$designSystem})

        {$componentBlock}

        ## Example

        {$exampleBlock}
        PROMPT;
    }

    protected function buildComponentBlock(): string
    {
        $components = $this->registry->all();

        // Always include Stack as the root container
        $lines = ['Stack(children: ComponentRef[]) — Vertical layout container. Always use as root.'];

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

        return $this->buildFallbackExample();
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
        return 'openui_system_prompt_'.$this->registry->signature();
    }
}
