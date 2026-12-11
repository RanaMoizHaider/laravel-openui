<?php

namespace RMH\OpenUI\Support;

/**
 * Built-in functions and actions of OpenUI Lang 1.x (language spec sections 3.4 and 6.3).
 */
final class BuiltinCatalog
{
    /** @var array<string, string> signature => description */
    public const FUNCTIONS = [
        'Count(array) → number' => 'Array length',
        'First(array) → value' => 'First element',
        'Last(array) → value' => 'Last element',
        'Sum(array) → number' => 'Sum of a numeric array',
        'Avg(array) → number' => 'Average of a numeric array',
        'Min(array) → number' => 'Minimum of a numeric array',
        'Max(array) → number' => 'Maximum of a numeric array',
        'Filter(array, field, operator, value) → array' => 'Keep elements whose field matches. Operators: ==, !=, >, <, >=, <=, contains. Dot paths work in field',
        'Sort(array, field, direction?) → array' => 'Sort by field. Direction "asc" (default) or "desc"',
        'Round(number | number[], decimals?) → number | number[]' => 'Round to N decimal places (default 0)',
        'Abs(number | number[]) → number | number[]' => 'Absolute value',
        'Floor(number | number[]) → number | number[]' => 'Round down',
        'Ceil(number | number[]) → number | number[]' => 'Round up',
        'Each(array, varName, template) → array' => 'Evaluate the template once per element; varName is the loop variable and is only available inside the template',
    ];

    /** @var array<string, array{0: string, 1: string, 2: ?string}> name => [signature, description, requires] */
    public const ACTIONS = [
        'ToAssistant' => ['ToAssistant(message, context?)', 'Send a message to the assistant. The optional context is any value passed along as hidden data, e.g. `@ToAssistant("Show details", {orderId: 42})`', null],
        'OpenUrl' => ['OpenUrl(url)', 'Navigate to a URL', null],
        'Set' => ['Set($variable, value)', 'Set a `$variable` to a value', 'state'],
        'Reset' => ['Reset($variable, ...)', 'Restore `$variables` to their declared defaults', 'state'],
        'Run' => ['Run(ref)', 'Execute a Mutation or re-fetch a Query. A failed mutation skips the remaining steps', 'queries'],
    ];
}
