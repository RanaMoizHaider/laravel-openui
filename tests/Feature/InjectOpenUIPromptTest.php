<?php

namespace RMH\OpenUI\Tests\Feature;

use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Gateway\TextGenerationOptions;
use Laravel\Ai\PendingStep;
use Laravel\Ai\Promptable;
use Orchestra\Testbench\TestCase;
use RMH\OpenUI\Middleware\InjectOpenUIPrompt;
use RMH\OpenUI\OpenUIServiceProvider;
use RMH\OpenUI\Tests\Fixtures\FakeAgent;
use RMH\OpenUI\Tests\Fixtures\FakeAgentPrompt;
use RMH\OpenUI\Tests\Fixtures\OtherAgent;

class InjectOpenUIPromptTest extends TestCase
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
    }

    public function test_injects_openui_prompt_into_agent(): void
    {
        $prompt = new FakeAgentPrompt('You are a helpful assistant.');
        $middleware = new InjectOpenUIPrompt;

        $middleware->handle($prompt, fn ($p) => $p);

        $this->assertStringContainsString('OpenUI Lang', $prompt->instructions);
        $this->assertStringContainsString('Card', $prompt->instructions);
        $this->assertStringContainsString('You are a helpful assistant.', $prompt->instructions);
    }

    public function test_skips_injection_when_disabled(): void
    {
        config(['openui.enabled' => false]);

        $prompt = new FakeAgentPrompt('You are a helpful assistant.');
        $middleware = new InjectOpenUIPrompt;

        $middleware->handle($prompt, fn ($p) => $p);

        $this->assertEquals('You are a helpful assistant.', $prompt->instructions);
    }

    public function test_allows_listed_agent_when_allowed_agents_is_set(): void
    {
        config(['openui.allowed_agents' => [FakeAgent::class]]);

        // FakeAgent IS in the list — prompt should be injected
        $prompt = new FakeAgentPrompt('Base instructions.', FakeAgent::class);
        $middleware = new InjectOpenUIPrompt;

        $middleware->handle($prompt, fn ($p) => $p);

        $this->assertStringContainsString('OpenUI Lang', $prompt->instructions);
    }

    public function test_blocks_unlisted_agent_when_allowed_agents_is_set(): void
    {
        config(['openui.allowed_agents' => [FakeAgent::class]]);

        // OtherAgent is NOT in the list — prompt must NOT be injected
        $prompt = new FakeAgentPrompt('Base instructions.', OtherAgent::class);
        $middleware = new InjectOpenUIPrompt;

        $middleware->handle($prompt, fn ($p) => $p);

        $this->assertEquals('Base instructions.', $prompt->instructions);
    }

    public function test_all_agents_receive_prompt_when_allowed_list_is_empty(): void
    {
        config(['openui.allowed_agents' => []]);

        $prompt = new FakeAgentPrompt('Base instructions.', OtherAgent::class);
        $middleware = new InjectOpenUIPrompt;

        $middleware->handle($prompt, fn ($p) => $p);

        $this->assertStringContainsString('OpenUI Lang', $prompt->instructions);
    }

    public function test_append_placement(): void
    {
        config(['openui.system_prompt_placement' => 'append']);

        $prompt = new FakeAgentPrompt('Base instructions.');
        $middleware = new InjectOpenUIPrompt;

        $middleware->handle($prompt, fn ($p) => $p);

        $this->assertStringStartsWith('Base instructions.', $prompt->instructions);
        $this->assertStringContainsString('OpenUI Lang', $prompt->instructions);
    }

    public function test_prepend_placement(): void
    {
        config(['openui.system_prompt_placement' => 'prepend']);

        $prompt = new FakeAgentPrompt('Base instructions.');
        $middleware = new InjectOpenUIPrompt;

        $middleware->handle($prompt, fn ($p) => $p);

        // OpenUI prompt comes first; base instructions come at the end
        $this->assertStringStartsWith('You can respond using OpenUI Lang', $prompt->instructions);
        $this->assertStringEndsWith('Base instructions.', $prompt->instructions);
    }

    public function test_injects_into_immutable_pending_step(): void
    {
        $step = $this->pendingStep('Base instructions.');

        $result = (new InjectOpenUIPrompt)->handle($step, fn ($s) => $s);

        $this->assertNotSame($step, $result);
        $this->assertSame('Base instructions.', $step->instructions);
        $this->assertStringStartsWith('Base instructions.', $result->instructions);
        $this->assertStringContainsString('OpenUI Lang', $result->instructions);
    }

    public function test_pending_step_injection_is_idempotent(): void
    {
        $middleware = new InjectOpenUIPrompt;
        $once = $middleware->handle($this->pendingStep('Base.'), fn ($s) => $s);
        $twice = $middleware->handle($once, fn ($s) => $s);

        $this->assertSame($once->instructions, $twice->instructions);
    }

    public function test_pending_step_respects_allowed_agents(): void
    {
        $step = $this->pendingStep('Base.');
        config(['openui.allowed_agents' => [FakeAgent::class]]);

        $result = (new InjectOpenUIPrompt)->handle($step, fn ($s) => $s);

        $this->assertSame('Base.', $result->instructions);

        config(['openui.allowed_agents' => [get_class($step->options->agent)]]);

        $result = (new InjectOpenUIPrompt)->handle($step, fn ($s) => $s);

        $this->assertStringContainsString('OpenUI Lang', $result->instructions);
    }

    protected function pendingStep(string $instructions): object
    {
        if (! class_exists(PendingStep::class)) {
            $this->markTestSkipped('laravel/ai PendingStep requires ^1.0.');
        }

        $agent = new class implements Agent
        {
            use Promptable;

            public function instructions(): string
            {
                return 'x';
            }
        };

        return new PendingStep(
            number: 0,
            isFinalStep: false,
            provider: 'openai',
            model: 'gpt',
            instructions: $instructions,
            messages: [],
            tools: [],
            schema: null,
            options: new TextGenerationOptions(agent: $agent),
        );
    }
}
