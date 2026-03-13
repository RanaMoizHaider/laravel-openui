<?php

namespace RMH\OpenUI\Tests\Fixtures;

/**
 * Minimal stand-in for Laravel\Ai\Prompts\AgentPrompt.
 *
 * The $agent property must be a real named class (not anonymous) so that
 * get_class($prompt->agent) returns a predictable FQCN that can be compared
 * against the `openui.allowed_agents` config array.
 */
class FakeAgentPrompt
{
    public string $instructions;

    public object $agent;

    public function __construct(string $instructions, string $agentClass = FakeAgent::class)
    {
        $this->instructions = $instructions;
        $this->agent = new $agentClass;
    }
}
