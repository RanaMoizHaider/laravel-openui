# laravel-openui

[![Latest Version on Packagist](https://img.shields.io/packagist/v/rmh/laravel-openui.svg)](https://packagist.org/packages/rmh/laravel-openui)
[![Tests](https://img.shields.io/github/actions/workflow/status/ranamoizhaider/laravel-openui/tests.yml?label=tests)](https://github.com/ranamoizhaider/laravel-openui/actions)
[![License](https://img.shields.io/github/license/ranamoizhaider/laravel-openui)](LICENSE.md)

**OpenUI Generative UI integration for the Laravel AI SDK.**

This package connects [OpenUI](https://openui.com) — the open standard for Generative UI — with the [Laravel AI SDK](https://laravel.com/docs/12.x/ai-sdk). It handles system prompt injection, component library management, caching, and streaming, so your agents can respond with structured, interactive UI instead of plain text.

---

## How It Works

OpenUI works in four steps:

```
Component Library → System Prompt → LLM → OpenUI Lang → Frontend Renderer
```

1. You define which React components the LLM is allowed to generate.
2. This package injects a system prompt into your agent's instructions describing those components and the OpenUI Lang syntax.
3. The LLM responds in OpenUI Lang (a compact, streaming-native format).
4. Your frontend's `<Renderer />` from `@openuidev/react-lang` parses and renders it live.

---

## Installation

```bash
composer require rmh/laravel-openui
```

Publish the config file:

```bash
php artisan vendor:publish --tag=openui
```

---

## Quick Start

### Option 1: Global Middleware (zero-touch, all agents)

Register the middleware once in your `AppServiceProvider` and every agent will automatically receive the OpenUI system prompt:

```php
// app/Providers/AppServiceProvider.php

use RMH\OpenUI\Middleware\InjectOpenUIPrompt;
use Laravel\Ai\Facades\Ai;

public function boot(): void
{
    Ai::middleware([InjectOpenUIPrompt::class]);
}
```

Your agents need no changes. Stream the response back to your OpenUI frontend:

```php
Route::post('/chat', function (Request $request) {
    return MyAgent::make()
        ->stream($request->input('message'))
        ->usingVercelDataProtocol();
});
```

---

### Option 2: `GeneratesUI` Trait (explicit opt-in per agent)

Add the trait to agents that should produce UI. Rename `instructions()` to `agentInstructions()`:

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
```

Toggle UI per call:

```php
// UI enabled (default)
HotelSearchAgent::make()->prompt('Find hotels in Paris');

// UI disabled for this call
HotelSearchAgent::make()->withoutUI()->prompt('Find hotels in Paris');
```

---

### Option 3: Per-agent Middleware

Add the middleware only to specific agents:

```php
use RMH\OpenUI\Middleware\InjectOpenUIPrompt;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasMiddleware;
use Laravel\Ai\Promptable;

class HotelSearchAgent implements Agent, HasMiddleware
{
    use Promptable;

    public function instructions(): string
    {
        return 'You are a helpful hotel search assistant.';
    }

    public function middleware(): array
    {
        return [new InjectOpenUIPrompt];
    }
}
```

---

### Option 4: Anonymous Agents / Inline Calls

```php
use RMH\OpenUI\Facades\OpenUI;
use function Laravel\Ai\{agent};

$response = agent(
    instructions: 'You are a travel assistant.' . "\n\n" . OpenUI::systemPrompt(),
)->prompt('Find hotels in Paris');
```

---

## Defining Your Component Library

### In `config/openui.php`

```php
'components' => [
    'Card' => [
        'title'       => 'string',
        'description' => 'string?',   // ? = optional
        'imageUrl'    => 'string?',
        'ctaLabel'    => 'string?',
    ],
    'Carousel' => [
        'cards' => 'Card[]',           // nested component reference
    ],
    'Table' => [
        'columns' => 'array',
        'rows'    => 'array',
    ],
    'Alert' => [
        'type'    => 'enum:info|success|warning|error',
        'title'   => 'string',
        'message' => 'string?',
    ],
],
```

Supported prop types: `string`, `int`, `float`, `bool`, `array`, `ComponentName[]`, `enum:a|b|c`. Append `?` to mark any type as optional.

---

### Via the Facade (programmatic / runtime)

```php
use RMH\OpenUI\Facades\OpenUI;

// Register one component
OpenUI::component('PriceTag', [
    'amount'   => 'string',
    'currency' => 'string?',
]);

// Register many at once
OpenUI::library([
    'Chart'     => ['type' => 'enum:bar|line|pie', 'data' => 'array'],
    'MapPin'    => ['lat' => 'float', 'lng' => 'float', 'label' => 'string?'],
]);
```

The cache is automatically invalidated when you add components via the facade.

---

### Via the Artisan Command

Scaffold a typed component definition class:

```bash
php artisan openui:component Card --props="title:string,description:string?,imageUrl:string?"
```

This generates `app/Ai/OpenUI/Components/CardComponent.php`. Register it in your service provider:

```php
use RMH\OpenUI\Facades\OpenUI;
use App\Ai\OpenUI\Components\CardComponent;

OpenUI::component((new CardComponent)->name(), (new CardComponent)->props());
```

---

### Export for Frontend

Export your component definitions to TypeScript/Zod for your frontend:

```bash
php artisan openui:export
```

This generates `resources/js/openui.ts` with Zod schemas:

```typescript
// Auto-generated by laravel-openui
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

**Export options:**

| Option | Description |
|--------|-------------|
| `--path=...` | Custom output path (default: `resources/js/openui.ts`) |
| `--format=zod\|ts\|json` | Output format (default: `zod`) |
| `--types` | TypeScript types only (shorthand for `--format=ts`) |
| `--force` | Overwrite existing file |

**Examples:**

```bash
# Export to custom path
php artisan openui:export --path=frontend/src/openui.ts

# Export TypeScript types only (no Zod)
php artisan openui:export --types

# Export as JSON
php artisan openui:export --format=json --path=schema.json

# Force overwrite
php artisan openui:export --force
```

---

## Configuration Reference

```php
// config/openui.php

'enabled'                => env('OPENUI_ENABLED', true),
'design_system'          => env('OPENUI_DESIGN_SYSTEM', 'shadcn'),
'stream_protocol'        => env('OPENUI_STREAM_PROTOCOL', 'vercel'),
'system_prompt_placement'=> 'append',  // 'append' | 'prepend'
'custom_system_prompt'   => null,      // override the entire generated prompt

'components' => [...],

'allowed_agents' => [],               // empty = all agents; list FQCN to restrict

'cache' => [
    'enabled' => env('OPENUI_CACHE_ENABLED', true),
    'store'   => env('OPENUI_CACHE_STORE', null),
    'ttl'     => env('OPENUI_CACHE_TTL', 3600),
],
```

---

## Linting Model Output

A lightweight, PHP-side validator for OpenUI Lang output (an alternative to the JS-only Autofix service). It does not repair output; it reports what is wrong so you can log it or ask the model to fix it.

```php
use RMH\OpenUI\Facades\OpenUI;

$result = OpenUI::lint($response->text);

$result->passes();      // no errors (warnings tolerated); passes(strict: true) also rejects warnings
$result->errors();      // list<Issue>
$result->feedback();    // "- line 2: [unknown-component] ..." bullet list for a retry prompt
```

Markdown fences, `]]>openui:` marker lines, comments and multi-line statements are handled like the upstream spec; line numbers refer to the original text. Each `Issue` has `code`, `severity` (`error`|`warning`), `message`, `line`, `statement` and `component`.

| Code | Severity | Meaning |
| --- | --- | --- |
| `empty-output`, `no-program`, `missing-root`, `root-not-component` | error | Nothing renderable / no valid entry |
| `unknown-component` | error | Not in the registry (suggests close matches; flags `Count(x)` missing its `@`) |
| `missing-required`, `too-many-args` | error | Positional argument count vs. the prop schema |
| `invalid-enum`, `type-mismatch`, `wrong-component` | error | Literal (or resolved reference) does not fit the prop type (`number` for a `string` prop is a warning) |
| `unresolved-reference` | error | Bare name with no matching statement |
| `inline-reserved` | error | `Query`/`Mutation` used inside a value position |
| `syntax-error`, `unterminated-string` | error | Unparseable statement |
| `orphan-statement`, `duplicate-statement`, `undeclared-state`, `unknown-function`, `skipped-line`, `trailing-tokens` | warning | Suspicious but renderable |

Expressions that cannot be evaluated statically (ternaries, function calls, member access) are not type-checked.

### Artisan command

```bash
php artisan openui:lint storage/app/response.txt
php artisan openui:lint response.txt --strict --json
cat response.txt | php artisan openui:lint
```

Exits non-zero on failure, so it works in CI.

### Middleware, event and retry

```php
use RMH\OpenUI\Middleware\InjectOpenUIPrompt;
use RMH\OpenUI\Middleware\LintOpenUIOutput;

public function middleware(): array
{
    return [new InjectOpenUIPrompt, new LintOpenUIOutput];
}
```

Enable it in `config/openui.php` (off by default):

```php
'lint' => [
    'enabled' => env('OPENUI_LINT_ENABLED', false),
    'fail_on' => 'error',   // or 'warning'
    'retry' => false,       // re-run once with the error list appended to the prompt
    'log' => true,
    'log_channel' => null,
    'functions' => [],      // custom @Functions that should not raise warnings
],
```

On failure the middleware logs a warning and dispatches `RMH\OpenUI\Events\OpenUILintFailed` (`output`, `result`, `agent`, `retried`). With `retry` on, a non-streaming response is retried once; streamed responses are linted after completion without a retry.

## Frontend Integration

### Option 1: Use Exported Schema (Recommended)

Export your component definitions and import them directly:

```bash
php artisan openui:export
```

Then in your frontend:

```tsx
import { Renderer, createLibrary, defineComponent } from '@openuidev/react-lang';
import { CardSchema, CarouselSchema } from './openui';
import { Card, Carousel } from './components';

const components = [
  defineComponent({
    name: 'Card',
    props: CardSchema,
    component: ({ props }) => <Card {...props} />,
  }),
  defineComponent({
    name: 'Carousel',
    props: CarouselSchema,
    component: ({ props }) => <Carousel {...props} />,
  }),
];

export const library = createLibrary({ root: 'Card', components });

<Renderer library={library} stream={streamFromLaravel} />
```

### Option 2: Manual Schema Definition

Define schemas manually on the frontend:

```tsx
import { Renderer, createLibrary, defineComponent } from '@openuidev/react-lang';
import { z } from 'zod';

const Card = defineComponent({
    name: 'Card',
    props: z.object({
        title: z.string(),
        description: z.string().optional(),
        imageUrl: z.string().optional(),
        ctaLabel: z.string().optional(),
    }),
    component: ({ props }) => <YourCardComponent {...props} />,
});

export const library = createLibrary({ root: 'Card', components: [Card] });

<Renderer library={library} stream={streamFromLaravel} />
```

---

## Inspecting the Generated System Prompt

```php
use RMH\OpenUI\Facades\OpenUI;

// View what's being injected
dd(OpenUI::systemPrompt());

// Flush and regenerate
OpenUI::flushCache();
```

---

## Testing

When writing tests for agents that use OpenUI, you can temporarily disable injection:

```php
config(['openui.enabled' => false]);
```

Or assert on the generated prompt:

```php
use RMH\OpenUI\Facades\OpenUI;

$this->assertStringContainsString('Card', OpenUI::systemPrompt());
```

---

## Changelog

Please see [CHANGELOG.md](CHANGELOG.md).

## License

MIT — see [LICENSE.md](LICENSE.md).
