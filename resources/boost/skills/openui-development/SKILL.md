---
name: openui-development
description: Builds OpenUI Generative UI integration for Laravel AI SDK agents. Handles component library definition, system prompt injection, schema export to TypeScript/Zod/JSON, and frontend integration patterns. Use when building, editing, updating, debugging, or testing OpenUI components, the GeneratesUI trait, InjectOpenUIPrompt middleware, openui:export or openui:component commands, or any generative UI functionality.
---

# Developing with laravel-openui

laravel-openui provides OpenUI Generative UI integration for the Laravel AI SDK, enabling agents to respond with structured, interactive UI instead of plain text.

## Core Concepts

**How It Works**

```
Component Library → System Prompt → LLM → OpenUI Lang → Frontend Renderer
```

1. Define React components in PHP
2. Package injects system prompt describing components and OpenUI Lang syntax
3. LLM responds in OpenUI Lang format
4. Frontend `<Renderer />` from `@openuidev/react-lang` parses and renders it

## Decision Workflow

Determine the right integration approach:

Middleware approach? → Add `InjectOpenUIPrompt` to the agent's `middleware()` (HasMiddleware)
Explicit opt-in with toggles? → `GeneratesUI` trait with `withUI()` / `withoutUI()`
One-off usage? → Inline: `OpenUI::systemPrompt()` concatenated to instructions

## Basic Usage

### Per-agent Middleware

```php
use RMH\OpenUI\Middleware\InjectOpenUIPrompt;
use Laravel\Ai\Contracts\HasMiddleware;

class MyAgent implements Agent, HasMiddleware
{
    use Promptable;

    public function middleware(): array
    {
        return [new InjectOpenUIPrompt];
    }
}
```

On `laravel/ai` ^1.0 the middleware receives the immutable `PendingStep` and passes down a copy via `withInstructions()`.

### GeneratesUI Trait (Explicit Opt-In)

```php
use RMH\OpenUI\Concerns\GeneratesUI;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Promptable;

class HotelSearchAgent implements Agent
{
    use Promptable, GeneratesUI;

    protected function agentInstructions(): string
    {
        return 'You are a helpful hotel search assistant.';
    }
}

// Toggle at call time
HotelSearchAgent::make()->prompt('Find hotels in Paris');
HotelSearchAgent::make()->withoutUI()->prompt('Find hotels in Paris');
```

## Defining Components

### In Config

```php
// config/openui.php
'components' => [
    'Card' => [
        'title' => 'string',
        'description' => 'string?',
        'imageUrl' => 'string?',
    ],
    'Carousel' => [
        'cards' => 'Card[]',  // Component reference
    ],
    'Alert' => [
        'type' => 'enum:info|success|warning|error',
        'title' => 'string',
        'message' => 'string?',
    ],
    'List' => [
        'items' => 'string[]',  // Primitive array
        'ordered' => 'bool?',
    ],
],
```

### Via Facade

```php
use RMH\OpenUI\Facades\OpenUI;

OpenUI::component('PriceTag', ['amount' => 'string', 'currency' => 'string?']);

OpenUI::library([
    'Chart' => ['type' => 'enum:bar|line|pie', 'data' => 'array'],
]);
```

### Via Artisan Command

```bash
php artisan openui:component Card --props="title:string,description:string?"
```

Generates `app/Ai/OpenUI/Components/CardComponent.php`.

## Prop Types

| Type | Description | Example |
|------|-------------|---------|
| `string` | Required string | `'title' => 'string'` |
| `string?` | Optional string | `'description' => 'string?'` |
| `int`, `float`, `bool`, `array` | Scalars | `'count' => 'int?'` |
| `string[]`, `int[]`, etc. | Primitive arrays | `'items' => 'string[]'` |
| `ComponentName[]` | Component reference | `'cards' => 'Card[]'` |
| `enum:a\|b\|c` | Enum values | `'type' => 'enum:info\|warning'` |

## Schema Export

Export component definitions for frontend consumption:

```bash
# Zod schemas (default)
php artisan openui:export

# TypeScript types only
php artisan openui:export --types

# JSON format
php artisan openui:export --format=json

# Custom path
php artisan openui:export --path=frontend/src/openui.ts

# Force overwrite
php artisan openui:export --force
```

Output (Zod):

```typescript
import { z } from 'zod';

export const CardSchema = z.object({
  title: z.string(),
  description: z.string().optional(),
  imageUrl: z.string().optional(),
});

export const openUISchema = z.object({
  Card: CardSchema,
});
```

## Frontend Integration

### Option 1: Use Exported Schema

```bash
php artisan openui:export
```

```tsx
import { CardSchema, CarouselSchema } from './openui';
import { defineComponent, createLibrary, Renderer } from '@openuidev/react-lang';

const Card = defineComponent({
  name: 'Card',
  props: CardSchema,
  component: ({ props }) => <YourCard {...props} />,
});

export const library = createLibrary({ root: 'Card', components: [Card] });

<Renderer library={library} stream={streamFromLaravel} />
```

### Option 2: Manual Schema

```tsx
import { z } from 'zod';
import { defineComponent, createLibrary } from '@openuidev/react-lang';

const Card = defineComponent({
  name: 'Card',
  props: z.object({
    title: z.string(),
    description: z.string().optional(),
  }),
  component: ({ props }) => <YourCard {...props} />,
});
```

## Streaming

Return streamed OpenUI Lang from routes:

```php
use App\Ai\Agents\HotelAgent;

Route::post('/chat', function (Request $request) {
    return HotelAgent::make()
        ->stream($request->input('message'))
        ->usingVercelDataProtocol();
});
```

## Configuration

```php
// config/openui.php

'enabled' => env('OPENUI_ENABLED', true),
'design_system' => env('OPENUI_DESIGN_SYSTEM', 'shadcn'),
'system_prompt_placement' => 'append', // or 'prepend'
'custom_system_prompt' => null,        // Override generated prompt
'allowed_agents' => [],                 // Restrict to specific agents

'cache' => [
    'enabled' => true,
    'store' => null,
    'ttl' => 3600,
],
```

## Artisan Commands

| Command | Description |
|---------|-------------|
| `openui:component` | Scaffold typed component class |
| `openui:export` | Export schema to TypeScript/Zod/JSON |

## Facade Methods

```php
use RMH\OpenUI\Facades\OpenUI;

OpenUI::component('Card', ['title' => 'string']);
OpenUI::library(['Card' => [...], 'Table' => [...]]);
OpenUI::register(new CardComponent);
OpenUI::remove('Card');
OpenUI::reset();
OpenUI::systemPrompt();  // Get generated prompt
OpenUI::exportSchema();  // Get schema as array
OpenUI::flushCache();
OpenUI::registry();
OpenUI::builder();
OpenUI::exporter();
```

## Key Patterns

- Namespace: `RMH\OpenUI`
- Middleware: `InjectOpenUIPrompt` via `HasMiddleware`, or `GeneratesUI` trait
- Agent method: Rename `instructions()` to `agentInstructions()` when using trait
- Frontend: `@openuidev/react-lang` renderer

## Common Pitfalls

### Missing agentInstructions()

When using `GeneratesUI`, you must rename `instructions()` to `agentInstructions()`:

```php
// Wrong
public function instructions(): string { ... }

// Correct
protected function agentInstructions(): string { ... }
```

### Invalid Prop Types

Primitive arrays use lowercase: `string[]`, `int[]`, not `String[]`, `Int[]`.

Component references use PascalCase: `Card[]`, not `card[]`.

### Double Injection

If both middleware and trait are active, the trait guards against double injection automatically.

## Testing

```php
// Disable OpenUI in tests
config(['openui.enabled' => false]);

// Assert prompt contains component
use RMH\OpenUI\Facades\OpenUI;

$this->assertStringContainsString('Card', OpenUI::systemPrompt());
```

## Related Packages

- `laravel/ai` — Laravel AI SDK (required dependency)
- `@openuidev/react-lang` — Frontend renderer package