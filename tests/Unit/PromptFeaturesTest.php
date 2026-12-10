<?php

namespace RMH\OpenUI\Tests\Unit;

use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository as CacheRepository;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RMH\OpenUI\Support\ComponentRegistry;
use RMH\OpenUI\Support\ExtensionRegistry;
use RMH\OpenUI\Support\PromptFeatures;
use RMH\OpenUI\Support\SystemPromptBuilder;

class PromptFeaturesTest extends TestCase
{
    private function prompt(array $config = [], array $components = []): string
    {
        $registry = new ComponentRegistry;
        $registry->loadFromConfig($components ?: ['Card' => ['title' => 'string']]);

        $config = array_merge([
            'design_system' => 'shadcn',
            'cache' => ['enabled' => false],
        ], $config);

        return (new SystemPromptBuilder($registry, $config, new CacheRepository(new ArrayStore)))->build();
    }

    private function features(array $features): array
    {
        return ['features' => $features];
    }

    public function test_default_features_teach_state_expressions_builtins_and_actions_but_not_queries(): void
    {
        $prompt = $this->prompt();

        $this->assertStringContainsString('$name = defaultValue', $prompt);
        $this->assertStringContainsString('ternary `cond ? a : b`', $prompt);
        $this->assertStringContainsString('@Count(array)', $prompt);
        $this->assertStringContainsString('@Filter(array, field, operator, value)', $prompt);
        $this->assertStringContainsString('@ToAssistant(message, context?)', $prompt);
        $this->assertStringContainsString('@Set($variable, value)', $prompt);
        $this->assertStringNotContainsString('Query(', $prompt);
        $this->assertStringNotContainsString('Mutation(', $prompt);
        $this->assertStringNotContainsString('@Run', $prompt);
        $this->assertStringNotContainsString('## Edit Mode', $prompt);
        $this->assertStringNotContainsString('## Inline Mode', $prompt);
    }

    public function test_state_flag_off_removes_variables_and_set_reset(): void
    {
        $prompt = $this->prompt($this->features(['state' => false]));

        $this->assertStringNotContainsString('$binding', $prompt);
        $this->assertStringNotContainsString('@Set(', $prompt);
        $this->assertStringNotContainsString('@Reset(', $prompt);
        $this->assertStringContainsString('@ToAssistant', $prompt);
    }

    public function test_expressions_flag_off_removes_operators_and_dependent_features(): void
    {
        $prompt = $this->prompt($this->features(['expressions' => false, 'queries' => true]));

        $this->assertStringNotContainsString('ternary', $prompt);
        $this->assertStringNotContainsString('@Count(array)', $prompt);
        $this->assertStringNotContainsString('Query(', $prompt);
    }

    public function test_builtin_functions_flag_off_removes_builtins(): void
    {
        $prompt = $this->prompt($this->features(['builtin_functions' => false]));

        $this->assertStringNotContainsString('@Count(array)', $prompt);
        $this->assertStringNotContainsString('## Functions', $prompt);
    }

    public function test_actions_flag_off_removes_actions_section(): void
    {
        $prompt = $this->prompt($this->features(['actions' => false]));

        $this->assertStringNotContainsString('## Actions', $prompt);
        $this->assertStringNotContainsString('@OpenUrl', $prompt);
    }

    public function test_queries_flag_teaches_query_mutation_and_run(): void
    {
        $prompt = $this->prompt($this->features(['queries' => true]) + [
            'tools' => [
                'list_tickets' => ['description' => 'List tickets', 'params' => ['status' => 'string?']],
                'close_ticket',
            ],
        ]);

        $this->assertStringContainsString('## Query', $prompt);
        $this->assertStringContainsString('## Mutation', $prompt);
        $this->assertStringContainsString('@Run(ref)', $prompt);
        $this->assertStringContainsString('- list_tickets(status?: string) — List tickets', $prompt);
        $this->assertStringContainsString('- close_ticket', $prompt);
        $this->assertStringContainsString('Query statements', $prompt);
    }

    public function test_edit_and_inline_mode_flags(): void
    {
        $prompt = $this->prompt($this->features(['edit_mode' => true, 'inline_mode' => true]));

        $this->assertStringContainsString('## Edit Mode', $prompt);
        $this->assertStringContainsString('## Inline Mode', $prompt);
        $this->assertStringContainsString('```openui-lang', $prompt);
    }

    public function test_root_component_is_configurable(): void
    {
        $prompt = $this->prompt(['root_component' => 'Page'], ['Page' => ['children' => 'array']]);

        $this->assertStringContainsString('`root = Page(...)`', $prompt);
        $this->assertStringContainsString('The root component is `Page`', $prompt);
        $this->assertStringNotContainsString('Stack', $prompt);
    }

    public function test_default_root_is_stack(): void
    {
        $prompt = $this->prompt();

        $this->assertStringContainsString('root = Stack([child1, child2])', $prompt);
        $this->assertStringContainsString('Stack(children: ComponentRef[])', $prompt);
    }

    public function test_over_assertive_rules_are_gone(): void
    {
        $prompt = $this->prompt();

        $this->assertStringNotContainsString('NEVER use XML', $prompt);
        $this->assertStringNotContainsString('NEVER use JSON', $prompt);
        $this->assertStringNotContainsString('FIRST statement MUST', $prompt);
        $this->assertStringNotContainsString('always `Stack`', $prompt);
    }

    public function test_custom_functions_and_actions_from_config(): void
    {
        $prompt = $this->prompt([
            'functions' => ['Percent' => ['params' => ['part' => 'float', 'total' => 'float'], 'description' => 'Part as a percentage', 'returns' => 'string']],
            'actions' => ['CopyToClipboard' => ['params' => ['text' => 'string'], 'description' => 'Copy text']],
        ]);

        $this->assertStringContainsString('@Percent(part: float, total: float) → string — Part as a percentage', $prompt);
        $this->assertStringContainsString('- @CopyToClipboard(text: string) — Copy text', $prompt);
    }

    public function test_custom_functions_listed_even_without_builtins(): void
    {
        $prompt = $this->prompt([
            'features' => ['builtin_functions' => false],
            'functions' => ['Percent' => ['params' => ['part' => 'float']]],
        ]);

        $this->assertStringContainsString('@Percent(part: float)', $prompt);
        $this->assertStringNotContainsString('@Count(array)', $prompt);
    }

    public function test_reserved_and_lowercase_extension_names_are_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new ExtensionRegistry)->function('Count');
    }

    public function test_lowercase_extension_name_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new ExtensionRegistry)->action('copy');
    }

    public function test_spec_version_is_shown_and_defaults_to_latest(): void
    {
        $this->assertStringContainsString('spec 1.1', $this->prompt());
        $this->assertStringContainsString('spec 1.0', $this->prompt(['spec_version' => '1.0']));
    }

    public function test_pre_1_spec_disables_1x_features(): void
    {
        $features = new PromptFeatures(['spec_version' => '0.9', 'features' => ['queries' => true]]);

        $this->assertFalse($features->state);
        $this->assertFalse($features->queries);
        $this->assertFalse($features->builtin_functions);
    }

    public function test_invalid_spec_version_falls_back_to_latest(): void
    {
        $this->assertSame('1.1', (new PromptFeatures(['spec_version' => 'abc']))->specVersion());
    }

    public function test_cache_key_changes_with_features(): void
    {
        $registry = new ComponentRegistry;
        $registry->register('Card', ['title' => 'string']);
        $cache = new CacheRepository(new ArrayStore);

        $base = ['cache' => ['enabled' => true, 'ttl' => 60]];
        $a = (new SystemPromptBuilder($registry, $base, $cache))->build();
        $b = (new SystemPromptBuilder($registry, $base + ['features' => ['queries' => true]], $cache))->build();

        $this->assertNotSame($a, $b);
    }
}
