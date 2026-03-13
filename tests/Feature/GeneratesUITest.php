<?php

namespace RMH\OpenUI\Tests\Feature;

use Orchestra\Testbench\TestCase;
use RMH\OpenUI\Facades\OpenUI;
use RMH\OpenUI\OpenUIServiceProvider;

/**
 * Tests for the GeneratesUI trait via a concrete fake agent.
 *
 * We cannot import the trait on an anonymous class inside a test method
 * because traits cannot be used by anonymous classes in some PHP versions.
 * Instead we define concrete fixture classes at the bottom of this file.
 */
class GeneratesUITest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [OpenUIServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('openui.enabled', true);
        $app['config']->set('openui.components', [
            'Card' => ['title' => 'string'],
        ]);
        $app['config']->set('openui.cache.enabled', false);
        $app['config']->set('openui.examples', []);
        $app['config']->set('openui.additional_rules', []);
    }

    // -----------------------------------------------------------------------
    // Basic injection
    // -----------------------------------------------------------------------

    public function test_instructions_contains_base_and_openui_prompt(): void
    {
        $agent = new FakeGeneratesUIAgent;
        $instructions = $agent->instructions();

        $this->assertStringContainsString('I am a helpful agent.', $instructions);
        $this->assertStringContainsString('OpenUI Lang', $instructions);
    }

    // -----------------------------------------------------------------------
    // Placement
    // -----------------------------------------------------------------------

    public function test_append_placement(): void
    {
        config(['openui.system_prompt_placement' => 'append']);

        $agent = new FakeGeneratesUIAgent;
        $instructions = $agent->instructions();

        $this->assertStringStartsWith('I am a helpful agent.', $instructions);
        $this->assertStringContainsString('OpenUI Lang', $instructions);
    }

    public function test_prepend_placement(): void
    {
        config(['openui.system_prompt_placement' => 'prepend']);

        $agent = new FakeGeneratesUIAgent;
        $instructions = $agent->instructions();

        $this->assertStringStartsWith('You can respond using OpenUI Lang', $instructions);
        $this->assertStringEndsWith('I am a helpful agent.', $instructions);
    }

    // -----------------------------------------------------------------------
    // withUI / withoutUI
    // -----------------------------------------------------------------------

    public function test_with_ui_false_skips_injection(): void
    {
        $agent = (new FakeGeneratesUIAgent)->withUI(false);
        $instructions = $agent->instructions();

        $this->assertEquals('I am a helpful agent.', $instructions);
        $this->assertStringNotContainsString('OpenUI Lang', $instructions);
    }

    public function test_without_ui_skips_injection(): void
    {
        $agent = (new FakeGeneratesUIAgent)->withoutUI();
        $instructions = $agent->instructions();

        $this->assertEquals('I am a helpful agent.', $instructions);
    }

    public function test_with_ui_true_re_enables_injection(): void
    {
        $agent = (new FakeGeneratesUIAgent)->withoutUI()->withUI(true);
        $instructions = $agent->instructions();

        $this->assertStringContainsString('OpenUI Lang', $instructions);
    }

    // -----------------------------------------------------------------------
    // Global enabled flag
    // -----------------------------------------------------------------------

    public function test_skips_injection_when_globally_disabled(): void
    {
        config(['openui.enabled' => false]);

        $agent = new FakeGeneratesUIAgent;
        $instructions = $agent->instructions();

        $this->assertEquals('I am a helpful agent.', $instructions);
    }

    // -----------------------------------------------------------------------
    // Double-injection guard
    // -----------------------------------------------------------------------

    public function test_does_not_double_inject_when_prompt_already_present(): void
    {
        $openUI = OpenUI::systemPrompt();
        $agent = new FakeGeneratesUIAgentWithPreInjectedPrompt($openUI);

        $instructions = $agent->instructions();

        // The prompt must appear only once
        $this->assertEquals(1, substr_count($instructions, 'You can respond using OpenUI Lang'));
    }
}

// ---------------------------------------------------------------------------
// Fixture classes (cannot be anonymous for trait use in older PHP)
// ---------------------------------------------------------------------------

use RMH\OpenUI\Concerns\GeneratesUI;

class FakeGeneratesUIAgent
{
    use GeneratesUI;

    protected function agentInstructions(): string
    {
        return 'I am a helpful agent.';
    }
}

class FakeGeneratesUIAgentWithPreInjectedPrompt
{
    use GeneratesUI;

    public function __construct(private readonly string $injectedPrompt) {}

    protected function agentInstructions(): string
    {
        // Simulate: middleware already injected the OpenUI prompt into base instructions
        return 'I am a helpful agent.'."\n\n".$this->injectedPrompt;
    }
}
