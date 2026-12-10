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

];
