# Changelog

All notable changes to `laravel-openui` will be documented in this file.

## [Unreleased]

### Added
- System prompt updated to OpenUI Lang spec 1.x: `$state` variables, `@` built-ins (`@Count`, `@Filter`, `@Sort`, `@Sum`, ...), expressions and ternaries, actions (`@Set`, `@Reset`, `@Run`, `@ToAssistant`, `@OpenUrl`), and opt-in `Query` / `Mutation`
- `features` config (`state`, `expressions`, `builtin_functions`, `actions`, `queries`, `edit_mode`, `inline_mode`) so the prompt only teaches what the client supports
- `root_component`, `spec_version` and `tools` config keys
- Custom functions and actions via `functions` / `actions` config or `OpenUI::function()` / `OpenUI::action()`

### Changed
- Removed over-assertive hard-coded rules the spec does not state ("NEVER use XML/JSON", "first statement MUST be", "root is always Stack"). `Stack` remains the default root
- The prompt cache key now covers config, features and custom functions/actions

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