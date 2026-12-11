<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Enable / Disable OpenUI
    |--------------------------------------------------------------------------
    | Master toggle. When false, no system prompt injection occurs and all
    | middleware passes through cleanly — safe to deploy and toggle via env.
    */
    'enabled' => env('OPENUI_ENABLED', true),

    /*
    |--------------------------------------------------------------------------
    | Design System
    |--------------------------------------------------------------------------
    | Tells the LLM which component design system to reference. Built-in
    | values: 'shadcn', 'material', 'tailwind', 'custom'.
    | This is embedded in the generated system prompt.
    */
    'design_system' => env('OPENUI_DESIGN_SYSTEM', 'shadcn'),

    /*
    |--------------------------------------------------------------------------
    | Component Preset
    |--------------------------------------------------------------------------
    | A ready-made component library mirroring @openuidev/react-ui (Stack, Card,
    | Carousel, Table, Tabs, Callout, Stat, charts, Button(s), Form fields...).
    | Loaded before 'components' below, so anything you declare there overrides
    | the preset.
    |
    | 'shadcn' — the react-ui compatible library
    | 'none'   — only the components you define yourself
    |
    | Also available at runtime: OpenUI::usePreset('shadcn')
    */
    'preset' => env('OPENUI_PRESET', 'none'),

    /*
    |--------------------------------------------------------------------------
    | Language Spec Version
    |--------------------------------------------------------------------------
    | The OpenUI Lang spec version the prompt targets (see
    | https://github.com/thesysdev/openui/tree/main/spec). null = latest known
    | (1.1). Set it to match your frontend's @openuidev/lang-core version.
    | A major version below 1 turns off every 1.x feature below.
    */
    'spec_version' => env('OPENUI_SPEC_VERSION'),

    /*
    |--------------------------------------------------------------------------
    | Root Component
    |--------------------------------------------------------------------------
    | The component the `root` statement must produce. It should match the
    | `root` of your frontend library. Register it under `components` to
    | document its props; 'Stack' is described automatically if you do not.
    */
    'root_component' => env('OPENUI_ROOT_COMPONENT', 'Stack'),

    /*
    |--------------------------------------------------------------------------
    | Language Features
    |--------------------------------------------------------------------------
    | The prompt only teaches features you enable here, so enable only what
    | your frontend client supports.
    |
    | state             — $variables, two-way `$binding` props, @Set / @Reset
    | expressions       — member access, indexing, operators, ternaries
    | builtin_functions — @Count, @Filter, @Sort, @Sum, @Avg, @Round, @Each, ...
    | actions           — @ToAssistant, @OpenUrl (and @Set/@Reset/@Run when available)
    | queries           — Query / Mutation / @Run; list the tools in `tools` below
    | edit_mode         — the model answers with changed statements only
    | inline_mode       — prose around fenced openui-lang blocks
    */
    'features' => [
        'state' => true,
        'expressions' => true,
        'builtin_functions' => true,
        'actions' => true,
        'queries' => false,
        'edit_mode' => false,
        'inline_mode' => false,
    ],

    /*
    |--------------------------------------------------------------------------
    | Tools (for Query / Mutation)
    |--------------------------------------------------------------------------
    | Only used when features.queries is true. Either a list of names, or a
    | map of name => ['description' => '...', 'params' => ['arg' => 'string?']].
    */
    'tools' => [],

    /*
    |--------------------------------------------------------------------------
    | Custom Functions & Actions
    |--------------------------------------------------------------------------
    | Functions and actions your frontend library registers
    | (defineFunction / defineAction). They are described in the prompt only;
    | implement them client-side. Names must start uppercase and must not clash
    | with built-ins. Also available via OpenUI::function() / OpenUI::action().
    |
    | 'functions' => ['Percent' => ['params' => ['part' => 'float', 'total' => 'float'], 'description' => '...', 'returns' => 'string']],
    | 'actions'   => ['CopyToClipboard' => ['params' => ['text' => 'string'], 'description' => '...']],
    */
    'functions' => [],
    'actions' => [],

    /*
    |--------------------------------------------------------------------------
    | Stream Protocol
    |--------------------------------------------------------------------------
    | NOTE: This key is a frontend-only convention. The Laravel package does NOT
    | read or act on this value. It is published here so your frontend code
    | (e.g. @openuidev/react-headless) can share a single source of truth via
    | the /config endpoint or a JS-accessible config bridge.
    |
    | 'vercel'  — Vercel AI SDK data stream protocol
    | 'raw'     — Plain text / SSE, parse yourself on the frontend
    */
    'stream_protocol' => env('OPENUI_STREAM_PROTOCOL', 'vercel'),

    /*
    |--------------------------------------------------------------------------
    | System Prompt Placement
    |--------------------------------------------------------------------------
    | 'append'  — OpenUI instructions are added AFTER your agent's instructions.
    | 'prepend' — OpenUI instructions come BEFORE your agent's instructions.
    */
    'system_prompt_placement' => 'append',

    /*
    |--------------------------------------------------------------------------
    | Custom System Prompt Override
    |--------------------------------------------------------------------------
    | When set, completely replaces the auto-generated OpenUI system prompt.
    | Useful if you maintain your own OpenUI Lang spec text.
    */
    'custom_system_prompt' => null,

    /*
    |--------------------------------------------------------------------------
    | Component Library
    |--------------------------------------------------------------------------
    | Define the components the LLM is allowed to generate. Each entry maps
    | a component name to its prop schema. The schema is used to build the
    | system prompt and to validate/hint the LLM's output.
    |
    | Prop types: 'string', 'string?', 'int', 'int?', 'bool', 'bool?',
    |             'float', 'float?', 'array', 'ComponentName[]', 'enum:a|b|c'
    |
    | You can also register components programmatically via:
    |   OpenUI::component('Card', ['title' => 'string', ...])
    |   OpenUI::library([...])
    */
    'components' => [
        'Card' => [
            'title' => 'string',
            'description' => 'string?',
            'imageUrl' => 'string?',
            'ctaLabel' => 'string?',
            'badge' => 'string?',
        ],
        'Carousel' => [
            'cards' => 'Card[]',
        ],
        'Table' => [
            'columns' => 'array',
            'rows' => 'array',
            'caption' => 'string?',
        ],
        'List' => [
            'items' => 'string[]',
            'ordered' => 'bool?',
        ],
        'Form' => [
            'fields' => 'array',
            'submitLabel' => 'string?',
            'method' => 'enum:get|post',
        ],
        'Stat' => [
            'label' => 'string',
            'value' => 'string',
            'trend' => 'enum:up|down|neutral?',
            'delta' => 'string?',
        ],
        'Alert' => [
            'type' => 'enum:info|success|warning|error',
            'title' => 'string',
            'message' => 'string?',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Allowed Agents
    |--------------------------------------------------------------------------
    | Restrict automatic OpenUI injection to specific agent classes.
    | Empty array means ALL agents receive the OpenUI system prompt when the
    | global middleware is registered. List fully-qualified class names to
    | restrict, e.g: [\App\Ai\Agents\HotelAgent::class]
    */
    'allowed_agents' => [],

    /*
    |--------------------------------------------------------------------------
    | System Prompt Caching
    |--------------------------------------------------------------------------
    | The generated system prompt is deterministic for a given component library.
    | Enable caching to avoid re-generating it on every request.
    */
    'cache' => [
        'enabled' => env('OPENUI_CACHE_ENABLED', true),
        'store' => env('OPENUI_CACHE_STORE', null), // null = default cache store
        'ttl' => env('OPENUI_CACHE_TTL', 3600),
    ],

    /*
    |--------------------------------------------------------------------------
    | Examples
    |--------------------------------------------------------------------------
    | One or more example exchanges to include in the generated system prompt.
    | Each entry is an array with 'user' and 'assistant' keys. The assistant
    | value should be a valid OpenUI Lang snippet demonstrating correct usage.
    |
    | Leave empty to use the built-in fallback example.
    */
    'examples' => [],

    /*
    |--------------------------------------------------------------------------
    | Additional Rules
    |--------------------------------------------------------------------------
    | Extra bullet-point rules appended to the OpenUI Lang syntax section of
    | the generated system prompt. Use this to add project-specific constraints
    | (e.g. "Always include a ctaLabel on Card components.").
    |
    | Each entry is a plain string that will be rendered as a bullet point.
    */
    'additional_rules' => [],

    /*
    |--------------------------------------------------------------------------
    | Output Linting
    |--------------------------------------------------------------------------
    | Validates model output against the component library (see OpenUI::lint()
    | and `php artisan openui:lint`). The LintOpenUIOutput middleware only
    | runs when 'enabled' is true.
    |
    | fail_on   — 'error' or 'warning': the severity that counts as a failure.
    | retry     — re-run the prompt once with the error list appended
    |             (non-streaming responses only).
    | log       — log failures; log_channel null = default channel.
    | functions — extra custom "@Function" names that should not raise warnings.
    */
    'lint' => [
        'enabled' => env('OPENUI_LINT_ENABLED', false),
        'fail_on' => 'error',
        'retry' => env('OPENUI_LINT_RETRY', false),
        'log' => true,
        'log_channel' => null,
        'functions' => [],
    ],

    /*
    |--------------------------------------------------------------------------
    | LibrarySpec
    |--------------------------------------------------------------------------
    | Metadata for the upstream OpenUI LibrarySpec emitted by
    | `php artisan openui:export --format=spec` and OpenUI::spec().
    |
    | id / version / root are optional. 'root' must name a registered component.
    | 'groups' is a list of ['name' => ..., 'components' => [...], 'notes' => [...]].
    | 'functions' and 'actions' map a PascalCase name to
    | ['description' => ..., 'params' => ['arg' => 'string'], 'returns' => 'string'].
    */
    'spec' => [
        'id' => null,
        'version' => null,
        'root' => null,
        'groups' => [],
        'functions' => [],
        'actions' => [],
    ],

];
