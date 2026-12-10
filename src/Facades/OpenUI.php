<?php

namespace RMH\OpenUI\Facades;

use Illuminate\Support\Facades\Facade;
use RMH\OpenUI\Contracts\OpenUIComponent;
use RMH\OpenUI\OpenUIManager;
use RMH\OpenUI\Support\ComponentRegistry;
use RMH\OpenUI\Support\Lint\LintResult;
use RMH\OpenUI\Support\SystemPromptBuilder;

/**
 * @method static OpenUIManager component(string $name, array $props)
 * @method static OpenUIManager register(OpenUIComponent $component)
 * @method static OpenUIManager library(array $components)
 * @method static OpenUIManager remove(string $name)
 * @method static OpenUIManager reset()
 * @method static string systemPrompt()
 * @method static void flushCache()
 * @method static LintResult lint(string $output)
 * @method static ComponentRegistry registry()
 * @method static SystemPromptBuilder builder()
 *
 * @see OpenUIManager
 */
class OpenUI extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return 'openui';
    }
}
