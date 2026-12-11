# laravel-openui

[![Latest Version on Packagist](https://img.shields.io/packagist/v/rmh/laravel-openui.svg)](https://packagist.org/packages/rmh/laravel-openui)
[![Tests](https://img.shields.io/github/actions/workflow/status/ranamoizhaider/laravel-openui/tests.yml?label=tests)](https://github.com/ranamoizhaider/laravel-openui/actions)
[![License](https://img.shields.io/github/license/ranamoizhaider/laravel-openui)](LICENSE.md)

**OpenUI Generative UI integration for the Laravel AI SDK.**

This package connects [OpenUI](https://openui.com) — the open standard for Generative UI — with the [Laravel AI SDK](https://laravel.com/docs/12.x/ai-sdk). It handles system prompt injection, component library management, caching, and streaming, so your agents can respond with structured, interactive UI instead of plain text.

**Requirements:** PHP 8.3+, Laravel 12 or 13, `laravel/ai` ^0.3 or ^1.0.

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

## Quickstart

```bash
composer require rmh/laravel-openui
php artisan openui:install --all --preset=shadcn
npm install @openuidev/react-lang @openuidev/react-ui zod
```

`openui:install` publishes `config/openui.php`, sets `OPENUI_PRESET` in `.env`, and (with `--all`, or when you answer yes to the prompts) scaffolds:

| Flag | Creates |
|------|---------|
| `--controller` | `app/Http/Controllers/OpenUIChatController.php` + `POST /openui/chat` route |
| `--frontend` | `resources/js/pages/openui-chat.tsx` (Inertia/React page using `<Renderer>`) |
| `--preset=shadcn\|none` | Component preset written to `.env` |
| `--force` | Overwrite existing files |

Add a page route and open it:

```php
Route::inertia('/openui', 'openui-chat');
```

The controller streams the model's OpenUI Lang as plain text; the page accumulates it and renders it live:

```tsx
import { Renderer } from '@openuidev/react-lang';
import { openuiLibrary } from '@openuidev/react-ui/genui-lib';

<Renderer response={response} library={openuiLibrary} isStreaming={isStreaming} />
```

`response` is the OpenUI Lang text received so far; `isStreaming` is `true` until the stream ends (it disables form interaction while the UI is incomplete).

Prefer to wire things yourself? Publish only the config:

```bash
php artisan vendor:publish --tag=openui
```

---

## Component Presets

A preset is a ready-made component library that mirrors the genui library in `@openuidev/react-ui`, so what the LLM is told it can generate matches what `openuiLibrary` can render.

```php
// config/openui.php (or OPENUI_PRESET in .env)
'preset' => 'shadcn',   // 'shadcn' | 'none'
```

```php
// or at runtime
OpenUI::usePreset('shadcn');
```

The `shadcn` preset includes:

| Group | Components |
|-------|------------|
| Layout | `Stack`, `Card`, `Carousel`, `Tabs` / `TabItem` |
| Content | `TextContent`, `Callout`, `Table` / `Col`, `Stat` |
| Charts | `BarChart`, `LineChart`, `AreaChart`, `PieChart`, `Series` |
| Actions | `Button`, `Buttons` |
| Forms | `Form`, `FormControl`, `Input`, `TextArea`, `Select` / `SelectItem`, `CheckBoxGroup`, `RadioGroup` |

Presets load first, so entries in `config('openui.components')` or `OpenUI::component()` override a preset component of the same name. `Stat` is a package-level KPI tile (react-ui's `MetricIndicator` has no label); if you use it, define a matching `Stat` component in your frontend library.

---

## Usage

### Option 1: Per-agent Middleware

On `laravel/ai` ^1.0, agent middleware is declared on the agent via the `HasMiddleware` contract and runs once per generation step. `InjectOpenUIPrompt` receives the SDK's immutable `PendingStep` and passes down a copy with the OpenUI prompt added to its instructions (idempotent across steps):

```php
use RMH\OpenUI\Middleware\InjectOpenUIPrompt;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasMiddleware;
use Laravel\Ai\Promptable;

class MyAgent implements Agent, HasMiddleware
{
    use Promptable;

    public function instructions(): string
    {
        return 'You are a helpful assistant.';
    }

    public function middleware(): array
    {
        return [new InjectOpenUIPrompt];
    }
}
```

Stream the response back to your OpenUI frontend:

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

### Option 3: Anonymous Agents / Inline Calls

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
| `--format=zod\|ts\|json\|spec` | Output format (default: `zod`). `spec` writes a LibrarySpec to `resources/js/openui.spec.json` by default |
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

### Export a LibrarySpec

Emit the upstream OpenUI [LibrarySpec](https://github.com/thesysdev/openui/blob/main/spec/prompt.md) (spec 1.0) so the frontend or `@openuidev/cli` can generate prompts and validate programs from the same definitions:

```bash
php artisan openui:export --format=spec
```

Or from code:

```php
$spec = OpenUI::spec();                 // array
$json = OpenUI::specJson(pretty: true); // string
$spec = OpenUI::spec(['id' => 'support', 'root' => 'Card']); // override config
```

Add descriptions (optional, backwards compatible) with the reserved `_description` key and array-style props:

```php
OpenUI::component('Card', [
    '_description' => 'A container for related content',
    'title' => ['type' => 'string', 'description' => 'Heading text'],
    'children' => 'Button[]',
]);
// or: OpenUI::component('Card', [...], 'A container for related content');
```

An `OpenUIComponent` class may also define `description(): string`. Plain `'string'` props keep working unchanged.

Spec metadata lives in `config/openui.php` under `spec` (`id`, `version`, `root`, `groups`, `functions`, `actions`):

```php
'spec' => [
    'id' => 'support',
    'version' => '1.2.0',
    'root' => 'Card',
    'groups' => [['name' => 'Layout', 'components' => ['Card']]],
    'functions' => ['Percent' => ['description' => 'Format as percent', 'params' => ['part' => 'int', 'total' => 'int'], 'returns' => 'string']],
    'actions' => ['CopyToClipboard' => ['description' => 'Copy text', 'params' => ['text' => 'string']]],
],
```

Output contains `schema` (`properties`, `$defs`, `functions`, `actions`), `components` (`signature`, `description`), `componentGroups`, `functions` and `actions`. Prop order is preserved because it is the positional order. `root` and group members must be registered components. Component refs to unregistered components degrade to `any`.

---

## Configuration Reference

```php
// config/openui.php

'enabled'                => env('OPENUI_ENABLED', true),
'design_system'          => env('OPENUI_DESIGN_SYSTEM', 'shadcn'),
'preset'                 => env('OPENUI_PRESET', 'none'),  // 'shadcn' | 'none'
'stream_protocol'        => env('OPENUI_STREAM_PROTOCOL', 'vercel'),
'system_prompt_placement'=> 'append',  // 'append' | 'prepend'
'custom_system_prompt'   => null,      // override the entire generated prompt

'spec_version'           => env('OPENUI_SPEC_VERSION'),     // null = latest (1.1)
'root_component'         => env('OPENUI_ROOT_COMPONENT', 'Stack'),

'features' => [                        // only enable what your frontend supports
    'state'             => true,       // $variables, $binding props, @Set / @Reset
    'expressions'       => true,       // operators, ternaries, member access
    'builtin_functions' => true,       // @Count, @Filter, @Sort, @Sum, @Each, ...
    'actions'           => true,       // @ToAssistant, @OpenUrl
    'queries'           => false,      // Query / Mutation / @Run (opt-in)
    'edit_mode'         => false,
    'inline_mode'       => false,
],
'tools'     => [],                     // tool names for Query/Mutation (when queries is on)
'functions' => [],                     // custom @Functions your frontend registers
'actions'   => [],                     // custom @Actions your frontend handles

'components' => [...],

'allowed_agents' => [],               // empty = all agents; list FQCN to restrict

'cache' => [
    'enabled' => env('OPENUI_CACHE_ENABLED', true),
    'store'   => env('OPENUI_CACHE_STORE', null),
    'ttl'     => env('OPENUI_CACHE_TTL', 3600),
],
```

### Language Features and the Generated Prompt

The generated prompt follows the [OpenUI Lang spec](https://github.com/thesysdev/openui/tree/main/spec) (1.x). It only teaches what you enable under `features`, because a prompt must not teach features the client does not support. Match these flags to your frontend library.

- **`root_component`** is the component the `root` statement produces (default `Stack`). Set it to your library's root, e.g. `'Page'`.
- **`state`**, **`expressions`**, **`builtin_functions`**, **`actions`** are on by default. **`queries`** is opt-in: it teaches `Query`, `Mutation` and `@Run`, and lists the `tools` you configure.
- **`spec_version`** sets the version shown in the prompt. A major version below 1 turns every 1.x feature off.

Register the custom functions and actions your frontend defines (`defineFunction` / `defineAction`) so the model can use them. They are described only, never executed, and must start with an uppercase letter and not clash with built-ins:

```php
OpenUI::function('Percent', ['part' => 'float', 'total' => 'float'], 'Part as a percentage', 'string');
OpenUI::action('CopyToClipboard', ['text' => 'string'], 'Copy text to the clipboard');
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

<Renderer response={response} library={library} isStreaming={isStreaming} />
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

<Renderer response={response} library={library} isStreaming={isStreaming} />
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

## CI Drift Detection & Doctor

Fail CI when the committed frontend file no longer matches your PHP component library:

```bash
php artisan openui:check                      # resources/js/openui.ts (zod)
php artisan openui:check --format=json --path=resources/js/openui.json
```

The command reuses `SchemaExporter`, ignores the auto-generated timestamp header, prints a `-`/`+` summary of differing lines, and exits non-zero on drift or a missing file. Fix with `php artisan openui:export --force`.

Diagnose your whole setup with:

```bash
php artisan openui:doctor [--strict] [--path=...] [--format=...]
```

It reports `PASS` / `WARN` / `FAIL` for config sanity, registered components, nested component references that don't exist, an empty library, the cache store, the installed `laravel/ai` version, the middleware, the estimated system prompt size (chars / 4; warns above ~4000 tokens) and frontend export freshness. It exits non-zero on any failure (`--strict` also fails on warnings). Note: `laravel/ai` has no global middleware registry to introspect, so the middleware check confirms the class is available rather than that you registered it.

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
