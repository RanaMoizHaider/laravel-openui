# Changelog

All notable changes to `laravel-openui` will be documented in this file.

## [Unreleased]

### Added
- Component presets: `shadcn` preset mirroring `@openuidev/react-ui` (Stack, Card, Carousel, Tabs, Table, Callout, Stat, charts, Button(s), form fields), selectable via `preset` config / `OPENUI_PRESET` or `OpenUI::usePreset()`
- `openui:install` command: publishes config, enables a preset, and scaffolds a streaming controller + route and an Inertia/React `<Renderer>` page
- Controller and React page stubs in `stubs/`

### Changed
- README quickstart rewritten around `openui:install`; frontend examples now use `<Renderer response library isStreaming />`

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