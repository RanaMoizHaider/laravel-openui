<?php

namespace RMH\OpenUI\Facades;

use Illuminate\Support\Facades\Facade;
use RMH\OpenUI\Contracts\OpenUIComponent;
use RMH\OpenUI\OpenUIManager;
use RMH\OpenUI\Support\ComponentRegistry;
use RMH\OpenUI\Support\Lint\LintResult;
use RMH\OpenUI\Support\SystemPromptBuilder;

/**
 * @method static OpenUIManager component(string $name, array $props, ?string $description = null)
 * @method static OpenUIManager register(OpenUIComponent $component)
 * @method static OpenUIManager library(array $components)
 * @method static OpenUIManager usePreset(string $name)
 * @method static OpenUIManager remove(string $name)
 * @method static OpenUIManager reset()
 * @method static OpenUIManager function(string $name, array $params = [], ?string $description = null, ?string $returns = null)
 * @method static OpenUIManager action(string $name, array $params = [], ?string $description = null)
 * @method static string systemPrompt()
 * @method static void flushCache()
 * @method static LintResult lint(string $output)
 * @method static array spec(array $options = [])
 * @method static string specJson(array $options = [], bool $pretty = false)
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
