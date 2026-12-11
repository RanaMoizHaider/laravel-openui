<?php

namespace RMH\OpenUI\Middleware;

use Closure;
use RMH\OpenUI\Facades\OpenUI;
use RMH\OpenUI\Support\PromptComposer;

/**
 * Laravel AI SDK agent middleware that injects the OpenUI system prompt.
 *
 * Per-agent (laravel/ai ^1.0, via the HasMiddleware contract):
 *   public function middleware(): array
 *   {
 *       return [new InjectOpenUIPrompt];
 *   }
 *
 * On laravel/ai ^1.0 the middleware receives a Laravel\Ai\PendingStep for every
 * generation step; it is immutable, so a revised copy (withInstructions) is
 * passed down the pipeline. For older/legacy pipelines that hand over a mutable
 * prompt object exposing ->instructions and ->agent, the object is updated in place.
 *
 * Restrict to specific agents via config('openui.allowed_agents').
 * Injection is idempotent: instructions that already contain the OpenUI prompt
 * (e.g. via the GeneratesUI trait) are left untouched.
 */
class InjectOpenUIPrompt
{
    public function handle(object $prompt, Closure $next): mixed
    {
        if (! config('openui.enabled', true)) {
            return $next($prompt);
        }

        if ($this->agentIsRestricted($prompt)) {
            return $next($prompt);
        }

        return $next($this->inject($prompt));
    }

    protected function resolveAgent(object $prompt): ?object
    {
        if (isset($prompt->agent) && is_object($prompt->agent)) {
            return $prompt->agent;
        }

        $agent = $prompt->options->agent ?? null;

        return is_object($agent) ? $agent : null;
    }

    protected function agentIsRestricted(object $prompt): bool
    {
        $allowedAgents = config('openui.allowed_agents', []);

        if (empty($allowedAgents)) {
            return false;
        }

        $agent = $this->resolveAgent($prompt);

        return $agent === null || ! in_array(get_class($agent), $allowedAgents);
    }

    protected function inject(object $prompt): object
    {
        $openUI = OpenUI::systemPrompt();
        $current = (string) ($prompt->instructions ?? '');

        if ($current !== '' && str_contains($current, $openUI)) {
            return $prompt;
        }

        $combined = PromptComposer::combine(
            $current,
            $openUI,
            config('openui.system_prompt_placement', 'append')
        );

        // laravel/ai ^1.0: immutable PendingStep.
        if (method_exists($prompt, 'withInstructions')) {
            return $prompt->withInstructions($combined);
        }

        $prompt->instructions = $combined;

        return $prompt;
    }
}
