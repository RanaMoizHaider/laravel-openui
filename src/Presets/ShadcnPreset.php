<?php

namespace RMH\OpenUI\Presets;

/**
 * Ready-made component library modelled on the genui library that ships with
 * `@openuidev/react-ui` (shadcn-flavoured layout, content, form and chart
 * primitives). Names and props follow react-ui wherever the PHP prop type
 * system can express them, so the same names can be rendered on the frontend
 * with `openuiLibrary` from `@openuidev/react-ui/genui-lib`.
 */
class ShadcnPreset
{
    public const NAME = 'shadcn';

    /**
     * @return array<string, array<string, string>>
     */
    public static function components(): array
    {
        return [
            // Layout
            'Stack' => [
                'children' => 'array',
                'direction' => 'enum:row|column?',
                'gap' => 'enum:none|xs|s|m|l|xl|2xl?',
                'align' => 'enum:start|center|end|stretch|baseline?',
                'justify' => 'enum:start|center|end|between|around|evenly?',
                'wrap' => 'bool?',
            ],
            'Card' => [
                'children' => 'array',
                'variant' => 'enum:card|sunk|clear?',
            ],
            'Carousel' => [
                'items' => 'array',
            ],
            'Tabs' => [
                'items' => 'TabItem[]',
            ],
            'TabItem' => [
                'value' => 'string',
                'trigger' => 'string',
                'content' => 'array',
            ],

            // Content
            'TextContent' => [
                'text' => 'string',
                'size' => 'enum:small|default|large|small-heavy|large-heavy?',
            ],
            'Callout' => [
                'variant' => 'enum:info|warning|error|success|neutral',
                'title' => 'string',
                'description' => 'string',
            ],
            'Table' => [
                'columns' => 'Col[]',
            ],
            'Col' => [
                'label' => 'string',
                'data' => 'array',
                'type' => 'enum:string|number|action?',
            ],
            'Stat' => [
                'label' => 'string',
                'value' => 'string',
                'subtext' => 'string?',
                'trendDirection' => 'enum:up|down?',
                'trendValue' => 'float?',
            ],

            // Charts
            'BarChart' => [
                'labels' => 'string[]',
                'series' => 'Series[]',
                'variant' => 'enum:grouped|stacked?',
                'xLabel' => 'string?',
                'yLabel' => 'string?',
            ],
            'LineChart' => [
                'labels' => 'string[]',
                'series' => 'Series[]',
                'xLabel' => 'string?',
                'yLabel' => 'string?',
            ],
            'AreaChart' => [
                'labels' => 'string[]',
                'series' => 'Series[]',
                'xLabel' => 'string?',
                'yLabel' => 'string?',
            ],
            'PieChart' => [
                'labels' => 'string[]',
                'values' => 'float[]',
                'variant' => 'enum:pie|donut?',
            ],
            'Series' => [
                'category' => 'string',
                'values' => 'float[]',
            ],

            // Actions
            'Button' => [
                'label' => 'string',
                'variant' => 'enum:primary|secondary|tertiary?',
                'type' => 'enum:normal|destructive?',
                'size' => 'enum:extra-small|small|medium|large?',
            ],
            'Buttons' => [
                'buttons' => 'Button[]',
                'direction' => 'enum:row|column?',
            ],

            // Forms
            'Form' => [
                'name' => 'string',
                'buttons' => 'array',
                'fields' => 'FormControl[]',
            ],
            'FormControl' => [
                'label' => 'string',
                'input' => 'array',
                'hint' => 'string?',
            ],
            'Input' => [
                'name' => 'string',
                'placeholder' => 'string?',
                'type' => 'enum:text|email|password|number|url?',
            ],
            'TextArea' => [
                'name' => 'string',
                'placeholder' => 'string?',
            ],
            'Select' => [
                'name' => 'string',
                'items' => 'SelectItem[]',
                'placeholder' => 'string?',
            ],
            'SelectItem' => [
                'value' => 'string',
                'label' => 'string',
            ],
            'CheckBoxGroup' => [
                'name' => 'string',
                'items' => 'array',
            ],
            'RadioGroup' => [
                'name' => 'string',
                'items' => 'array',
            ],
        ];
    }
}
