<?php

namespace RMH\OpenUI;

use RMH\OpenUI\Contracts\OpenUIComponent;
use RMH\OpenUI\Presets\PresetRepository;
use RMH\OpenUI\Support\ComponentRegistry;
use RMH\OpenUI\Support\SchemaExporter;
use RMH\OpenUI\Support\SystemPromptBuilder;

class OpenUIManager
{
    public function __construct(
        protected ComponentRegistry $registry,
        protected SystemPromptBuilder $builder,
        protected SchemaExporter $exporter,
    ) {}

    /**
     * Register a single component into the library.
     *
     * Usage:
     *   OpenUI::component('Card', ['title' => 'string', 'description' => 'string?'])
     */
    public function component(string $name, array $props): static
    {
        $this->registry->register($name, $props);
        $this->builder->flush();

        return $this;
    }

    /**
     * Register a component from an OpenUIComponent instance.
     *
     * Usage:
     *   OpenUI::register(new CardComponent)
     */
    public function register(OpenUIComponent $component): static
    {
        $this->registry->register($component->name(), $component->props());
        $this->builder->flush();

        return $this;
    }

    /**
     * Register multiple components at once.
     *
     * Usage:
     *   OpenUI::library([
     *       'Card'  => ['title' => 'string'],
     *       'Table' => ['columns' => 'array', 'rows' => 'array'],
     *   ])
     */
    public function library(array $components): static
    {
        $this->registry->registerMany($components);
        $this->builder->flush();

        return $this;
    }

    /**
     * Load a ready-made component library preset ('shadcn'), adding its
     * components to the registry. Existing components with the same name are
     * replaced; pass 'none' to leave the registry untouched.
     *
     * Usage:
     *   OpenUI::usePreset('shadcn')
     */
    public function usePreset(string $name): static
    {
        $this->registry->registerMany(PresetRepository::components($name));
        $this->builder->flush();

        return $this;
    }

    /**
     * Remove a registered component by name.
     *
     * Usage:
     *   OpenUI::remove('Card')
     */
    public function remove(string $name): static
    {
        $this->registry->remove($name);
        $this->builder->flush();

        return $this;
    }

    /**
     * Remove all registered components.
     *
     * Usage:
     *   OpenUI::reset()
     */
    public function reset(): static
    {
        $this->registry->reset();
        $this->builder->flush();

        return $this;
    }

    /**
     * Get the generated system prompt string.
     * Useful for injecting it manually or inspecting its content.
     */
    public function systemPrompt(): string
    {
        return $this->builder->build();
    }

    /**
     * Flush the cached system prompt.
     * Call this after dynamically updating the component library at runtime.
     */
    public function flushCache(): void
    {
        $this->builder->flush();
    }

    public function registry(): ComponentRegistry
    {
        return $this->registry;
    }

    public function builder(): SystemPromptBuilder
    {
        return $this->builder;
    }

    public function exporter(): SchemaExporter
    {
        return $this->exporter;
    }

    public function exportSchema(): array
    {
        return $this->exporter->toArray();
    }
}
