# Changelog

All notable changes to `laravel-openui` will be documented in this file.

## [Unreleased]

### Added
- Component presets: `shadcn` preset mirroring `@openuidev/react-ui` (Stack, Card, Carousel, Tabs, Table, Callout, Stat, charts, Button(s), form fields), selectable via `preset` config / `OPENUI_PRESET` or `OpenUI::usePreset()`
- `openui:install` command: publishes config, enables a preset, and scaffolds a streaming controller + route and an Inertia/React `<Renderer>` page
- Controller and React page stubs in `stubs/`
- System prompt updated to OpenUI Lang spec 1.x: `$state` variables, `@` built-ins (`@Count`, `@Filter`, `@Sort`, `@Sum`, ...), expressions and ternaries, actions (`@Set`, `@Reset`, `@Run`, `@ToAssistant`, `@OpenUrl`), and opt-in `Query` / `Mutation`
- `features` config (`state`, `expressions`, `builtin_functions`, `actions`, `queries`, `edit_mode`, `inline_mode`) so the prompt only teaches what the client supports
- `root_component`, `spec_version` and `tools` config keys
- Custom functions and actions via `functions` / `actions` config or `OpenUI::function()` / `OpenUI::action()`
- `openui:export --format=spec` and `OpenUI::spec()` / `OpenUI::specJson()` emit the upstream OpenUI LibrarySpec (`LibrarySpecBuilder`)
- Optional component descriptions (`_description` key, `description` argument, or `description()` on component classes) and prop descriptions (`['type' => 'string', 'description' => '...']`)
- `spec` config block for `id`, `version`, `root`, `groups`, custom `functions` and `actions`
- `openui:check` command: exits non-zero when the committed frontend export differs from the PHP registry (CI drift detection)
- `openui:doctor` command: pass/warn/fail diagnostics for config, components, nested refs, cache, `laravel/ai`, middleware, prompt size and export freshness
- Output linter: `OpenUI::lint($output)` validates OpenUI Lang model output (fence extraction, statements, unknown components, argument count, required props, enum/type checks, unresolved references, orphans, missing `root`) and returns a structured `LintResult` of `Issue` objects
- `openui:lint {file?}` artisan command (`--strict`, `--json`; reads STDIN when no file is given)
- `LintOpenUIOutput` Laravel AI SDK middleware, `OpenUILintFailed` event and a `lint` config block (disabled by default) with optional single retry that appends the error list to the prompt

### Changed
- README quickstart rewritten around `openui:install`; frontend examples now use `<Renderer response library isStreaming />`
- Removed over-assertive hard-coded rules the spec does not state ("NEVER use XML/JSON", "first statement MUST be", "root is always Stack"). `Stack` remains the default root
- The prompt cache key now covers config, features and custom functions/actions

## [0.2.0] - 2026-12-10

### Added
- Support for `laravel/ai` ^1.0 (in addition to ^0.3) and Laravel 13 (in addition to 12)
- `InjectOpenUIPrompt` now handles the SDK's immutable `PendingStep` (via `withInstructions()`), resolving the agent from `$step->options->agent`

### Changed
- `InjectOpenUIPrompt` is idempotent: it will not inject the OpenUI prompt twice (e.g. on multi-step runs or alongside `GeneratesUI`)
- README and Boost skill now document per-agent `HasMiddleware` registration; `Ai::middleware()` is not part of laravel/ai 1.x
- CI matrix covers PHP 8.3/8.4/8.5 with `prefer-lowest` and `prefer-stable`

## [0.1.1] - 2026-03-14

### Added
- AI guidelines and skill for Laravel Boost (`resources/boost/`)
- `openui-development` skill with comprehensive documentation for AI-assisted development

## [0.1.0] - 2026-03-14

Initial release. This package provides OpenUI Generative UI integration for the Laravel AI SDK.

### Features

**System Prompt Injection**
- `InjectOpenUIPrompt` middleware for automatic injection into all agents
- `GeneratesUI` trait for per-agent opt-in with `withUI()` / `withoutUI()` toggles

**Component Library Management**
- `OpenUIManager` and `OpenUI` Facade for programmatic registration
- `ComponentRegistry` for storage and validation

**Schema Export**
- `openui:export` command generates TypeScript/Zod/JSON from PHP definitions
- Supports `--format=zod|ts|json`, `--types`, `--path`, `--force` options

**Artisan Commands**
- `openui:component` — Scaffold typed component classes
- `openui:export` — Export schemas for frontend consumption

**Configuration**
- `config/openui.php` with design system, placement, caching controls
- `allowed_agents` restriction list
- Custom system prompt override

**Prop Types**
- Scalars: `string`, `int`, `float`, `bool`, `array` (with optional `?` suffix)
- Arrays: `string[]`, `int[]`, `float[]`, `bool[]`, `array[]`, `ComponentName[]`
- Enums: `enum:a|b|c`

### Testing
- 73 tests, 121 assertions