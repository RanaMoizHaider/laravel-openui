<?php

namespace RMH\OpenUI\Concerns;

use RMH\OpenUI\Facades\OpenUI;
use RMH\OpenUI\Support\PromptComposer;

/**
 * Add this trait to any Laravel AI SDK agent to opt-in to OpenUI Lang output.
 *
 * Your agent must rename its instructions method to `agentInstructions()`.
 * This trait's `instructions()` method will then compose the final prompt.
 *
 * Usage:
 *
 *   class HotelSearchAgent implements Agent
 *   {
 *       use Promptable, GeneratesUI;
 *
 *       protected function agentInstructions(): string
 *       {
 *           return 'You are a helpful hotel search assistant.';
 *       }
 *   }
 *
 * You can toggle UI at call time:
 *   HotelSearchAgent::make()->withUI(false)->prompt('...');
 *   HotelSearchAgent::make()->withUI()->prompt('...');
 */
trait GeneratesUI
{
    protected bool $openUIEnabled = true;

    /**
     * Enable or disable OpenUI Lang output for this agent instance.
     */
    public function withUI(bool $enabled = true): static
    {
        $this->openUIEnabled = $enabled;

        return $this;
    }

    /**
     * Disable OpenUI Lang output for this agent instance.
     * Shorthand for ->withUI(false).
     */
    public function withoutUI(): static
    {
        return $this->withUI(false);
    }

    /**
     * Composed instructions: your agent's base instructions + the OpenUI system prompt.
     * Respects the `system_prompt_placement` config ('append' or 'prepend').
     *
     * Guards against double-injection: if the OpenUI prompt is already present in the
     * base instructions (e.g. because InjectOpenUIPrompt middleware also ran), it will
     * not be injected a second time.
     */
    public function instructions(): string
    {
        $base = $this->agentInstructions();

        if (! $this->shouldInjectOpenUI()) {
            return $base;
        }

        $openUI = OpenUI::systemPrompt();

        // Guard: skip if the OpenUI prompt is already present in the base instructions
        if (str_contains($base, $openUI)) {
            return $base;
        }

        return PromptComposer::combine(
            $base,
            $openUI,
            config('openui.system_prompt_placement', 'append')
        );
    }

    protected function shouldInjectOpenUI(): bool
    {
        return $this->openUIEnabled && config('openui.enabled', true);
    }

    /**
     * Define your agent's core instructions here instead of in instructions().
     * This method is called by the trait's instructions() method.
     */
    abstract protected function agentInstructions(): string;
}
