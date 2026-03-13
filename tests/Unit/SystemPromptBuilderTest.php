<?php

namespace RMH\OpenUI\Tests\Unit;

use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository as CacheRepository;
use PHPUnit\Framework\TestCase;
use RMH\OpenUI\Support\ComponentRegistry;
use RMH\OpenUI\Support\SystemPromptBuilder;

class SystemPromptBuilderTest extends TestCase
{
    private function makeBuilder(array $config = [], array $components = []): SystemPromptBuilder
    {
        $registry = new ComponentRegistry;

        if (! empty($components)) {
            $registry->loadFromConfig($components);
        }

        $defaults = [
            'custom_system_prompt' => null,
            'design_system' => 'shadcn',
            'cache' => ['enabled' => false, 'ttl' => 3600],
            'examples' => [],
            'additional_rules' => [],
        ];

        $cache = new CacheRepository(new ArrayStore);

        return new SystemPromptBuilder($registry, array_merge($defaults, $config), $cache);
    }

    // -----------------------------------------------------------------------
    // Basic output
    // -----------------------------------------------------------------------

    public function test_generated_prompt_contains_openui_lang_header(): void
    {
        $builder = $this->makeBuilder();
        $prompt = $builder->build();

        $this->assertStringContainsString('OpenUI Lang', $prompt);
    }

    public function test_generated_prompt_contains_design_system(): void
    {
        $builder = $this->makeBuilder(['design_system' => 'material']);
        $prompt = $builder->build();

        $this->assertStringContainsString('material', $prompt);
    }

    public function test_generated_prompt_lists_registered_components(): void
    {
        $builder = $this->makeBuilder([], [
            'Card' => ['title' => 'string', 'description' => 'string?'],
            'Table' => ['columns' => 'array', 'rows' => 'array'],
        ]);
        $prompt = $builder->build();

        $this->assertStringContainsString('Card', $prompt);
        $this->assertStringContainsString('Table', $prompt);
    }

    public function test_generated_prompt_includes_stack_root_docs(): void
    {
        $builder = $this->makeBuilder();
        $prompt = $builder->build();

        $this->assertStringContainsString('Stack', $prompt);
    }

    // -----------------------------------------------------------------------
    // Custom system prompt override
    // -----------------------------------------------------------------------

    public function test_custom_system_prompt_bypasses_generation(): void
    {
        $builder = $this->makeBuilder(['custom_system_prompt' => 'My custom prompt.']);
        $prompt = $builder->build();

        $this->assertEquals('My custom prompt.', $prompt);
    }

    // -----------------------------------------------------------------------
    // Additional rules
    // -----------------------------------------------------------------------

    public function test_additional_rules_appear_in_prompt(): void
    {
        $builder = $this->makeBuilder([
            'additional_rules' => [
                'Always include a ctaLabel on Card.',
                'Never omit the caption on Table.',
            ],
        ]);
        $prompt = $builder->build();

        $this->assertStringContainsString('Always include a ctaLabel on Card.', $prompt);
        $this->assertStringContainsString('Never omit the caption on Table.', $prompt);
    }

    public function test_no_additional_rules_section_when_empty(): void
    {
        $builder = $this->makeBuilder(['additional_rules' => []]);
        $prompt = $builder->build();

        // We should not see an empty bullet point
        $this->assertStringNotContainsString("- \n", $prompt);
    }

    // -----------------------------------------------------------------------
    // Examples from config
    // -----------------------------------------------------------------------

    public function test_config_examples_appear_in_prompt(): void
    {
        $builder = $this->makeBuilder([
            'examples' => [
                [
                    'user' => 'Show my dashboard.',
                    'assistant' => "root = Stack([s1])\ns1 = Stat(\"Revenue\", \"$1M\")",
                ],
            ],
        ]);
        $prompt = $builder->build();

        $this->assertStringContainsString('Show my dashboard.', $prompt);
        $this->assertStringContainsString('Stat("Revenue"', $prompt);
    }

    public function test_fallback_example_used_when_no_config_examples(): void
    {
        $builder = $this->makeBuilder(['examples' => []], ['Stat' => ['label' => 'string', 'value' => 'string']]);
        $prompt = $builder->build();

        // Fallback Stat example
        $this->assertStringContainsString('Stat(', $prompt);
    }

    public function test_carousel_card_fallback_example_used(): void
    {
        $builder = $this->makeBuilder(['examples' => []], [
            'Card' => ['title' => 'string'],
            'Carousel' => ['cards' => 'Card[]'],
        ]);
        $prompt = $builder->build();

        $this->assertStringContainsString('Carousel(', $prompt);
        $this->assertStringContainsString('Card(', $prompt);
    }

    // -----------------------------------------------------------------------
    // Caching
    // -----------------------------------------------------------------------

    public function test_cache_is_used_on_second_call(): void
    {
        $cache = new CacheRepository(new ArrayStore);

        $registry = new ComponentRegistry;
        $registry->register('Card', ['title' => 'string']);

        $config = [
            'custom_system_prompt' => null,
            'design_system' => 'shadcn',
            'cache' => ['enabled' => true, 'ttl' => 3600],
            'examples' => [],
            'additional_rules' => [],
        ];

        $builder = new SystemPromptBuilder($registry, $config, $cache);

        $first = $builder->build();
        // Call again with the same registry state — should return the cached value
        $second = $builder->build();

        $this->assertEquals($first, $second);
    }

    public function test_flush_clears_cache(): void
    {
        $cache = new CacheRepository(new ArrayStore);

        $registry = new ComponentRegistry;
        $registry->register('Card', ['title' => 'string']);

        $config = [
            'custom_system_prompt' => null,
            'design_system' => 'shadcn',
            'cache' => ['enabled' => true, 'ttl' => 3600],
            'examples' => [],
            'additional_rules' => [],
        ];

        $builder = new SystemPromptBuilder($registry, $config, $cache);

        $first = $builder->build();
        $builder->flush();

        $registry->register('Table', ['rows' => 'array']);
        $second = $builder->build();

        $this->assertNotEquals($first, $second);
        $this->assertStringContainsString('Table', $second);
    }
}
