<?php

namespace RMH\OpenUI\Middleware;

use Closure;
use RMH\OpenUI\Facades\OpenUI;
use RMH\OpenUI\Support\PromptComposer;

/**
 * Laravel AI SDK middleware that injects the OpenUI system prompt into any agent
 * without the agent needing to know about OpenUI at all.
 *
 * Register globally in a service provider:
 *   use Laravel\Ai\Facades\Ai;
 *   Ai::middleware([InjectOpenUIPrompt::class]);
 *
 * Or per-agent via the agent's middleware() method:
 *   public function middleware(): array
 *   {
 *       return [new InjectOpenUIPrompt];
 *   }
 *
 * Restrict to specific agents via config('openui.allowed_agents').
 *
 * The $prompt parameter is typed as object (rather than the concrete
 * Laravel\Ai\Prompts\AgentPrompt) because the middleware accesses
 * mutable properties ($prompt->instructions, $prompt->agent) that are
 * set by the AI SDK pipeline at runtime, not present on the read-only
 * AgentPrompt constructor. Using object keeps the middleware testable
 * without a full SDK boot.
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

        $this->inject($prompt);

        return $next($prompt);
    }

    protected function agentIsRestricted(object $prompt): bool
    {
        $allowedAgents = config('openui.allowed_agents', []);

        if (empty($allowedAgents)) {
            return false;
        }

        return ! in_array(get_class($prompt->agent), $allowedAgents);
    }

    protected function inject(object $prompt): void
    {
        $prompt->instructions = PromptComposer::combine(
            $prompt->instructions,
            OpenUI::systemPrompt(),
            config('openui.system_prompt_placement', 'append')
        );
    }
}
