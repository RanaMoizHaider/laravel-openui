<?php

namespace RMH\OpenUI\Tests\Feature;

use Orchestra\Testbench\TestCase;
use RMH\OpenUI\Facades\OpenUI;
use RMH\OpenUI\OpenUIServiceProvider;

class CustomExtensionsTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [OpenUIServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('openui.components', ['Card' => ['title' => 'string']]);
        $app['config']->set('openui.cache.enabled', false);
        $app['config']->set('openui.functions', ['Percent' => ['params' => ['part' => 'float', 'total' => 'float']]]);
    }

    public function test_config_functions_reach_the_prompt(): void
    {
        $this->assertStringContainsString('@Percent(part: float, total: float)', OpenUI::systemPrompt());
    }

    public function test_facade_registers_functions_and_actions(): void
    {
        $before = OpenUI::systemPrompt();

        OpenUI::function('Initials', ['name' => 'string'], 'First letters of a name', 'string')
            ->action('CopyToClipboard', ['text' => 'string'], 'Copy text');

        $after = OpenUI::systemPrompt();

        $this->assertStringNotContainsString('@Initials', $before);
        $this->assertStringContainsString('@Initials(name: string) → string — First letters of a name', $after);
        $this->assertStringContainsString('- @CopyToClipboard(text: string) — Copy text', $after);
    }
}
