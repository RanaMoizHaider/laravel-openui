<?php

namespace RMH\OpenUI\Contracts;

interface OpenUIComponent
{
    /**
     * The component name as used in OpenUI Lang (PascalCase).
     */
    public function name(): string;

    /**
     * The component's prop schema.
     *
     * Keys are prop names, values are type strings:
     *   'string', 'string?', 'int', 'int?', 'bool', 'bool?',
     *   'float', 'float?', 'array', 'ComponentName[]', 'enum:a|b|c'
     *
     * @return array<string, string>
     */
    public function props(): array;
}
