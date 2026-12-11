<?php

namespace RMH\OpenUI\Support;

use InvalidArgumentException;

/**
 * Builds the upstream OpenUI LibrarySpec (spec/prompt.md, section 2) from the
 * component registry.
 */
class LibrarySpecBuilder
{
    private const RESERVED_COMPONENTS = ['Query', 'Mutation', 'Action'];

    protected ?string $id = null;

    protected ?string $version = null;

    protected ?string $root = null;

    /** @var list<array{name: string, components: list<string>, notes?: list<string>}> */
    protected array $groups = [];

    /** @var array<string, array{description: ?string, params: array, returns: string}> */
    protected array $functions = [];

    /** @var array<string, array{description: ?string, params: array}> */
    protected array $actions = [];

    public function __construct(protected ComponentRegistry $registry) {}

    /**
     * Apply an options array (id, version, root, groups, functions, actions).
     */
    public function with(array $options): static
    {
        foreach (['id', 'version', 'root'] as $key) {
            if (array_key_exists($key, $options)) {
                $this->{$key} = $options[$key] === null ? null : (string) $options[$key];
            }
        }

        if (array_key_exists('groups', $options)) {
            $this->groups = [];
            foreach ((array) $options['groups'] as $group) {
                $this->group($group['name'] ?? '', (array) ($group['components'] ?? []), (array) ($group['notes'] ?? []));
            }
        }

        foreach ((array) ($options['functions'] ?? []) as $name => $def) {
            $this->function($name, $def['params'] ?? [], $def['description'] ?? null, $def['returns'] ?? 'string');
        }

        foreach ((array) ($options['actions'] ?? []) as $name => $def) {
            $this->action($name, $def['params'] ?? [], $def['description'] ?? null);
        }

        return $this;
    }

    public function id(?string $id): static
    {
        $this->id = $id;

        return $this;
    }

    public function version(?string $version): static
    {
        $this->version = $version;

        return $this;
    }

    public function root(?string $root): static
    {
        $this->root = $root;

        return $this;
    }

    /**
     * @param  list<string>  $components
     * @param  list<string>  $notes
     */
    public function group(string $name, array $components, array $notes = []): static
    {
        if ($name === '') {
            throw new InvalidArgumentException('OpenUI component group requires a name.');
        }

        $group = ['name' => $name, 'components' => array_values($components)];
        if ($notes !== []) {
            $group['notes'] = array_values($notes);
        }

        $this->groups[] = $group;

        return $this;
    }

    /**
     * Declare a custom pure function. Params use the prop type DSL, in positional order.
     *
     * @param  array<string, string|array{type: string, description?: string}>  $params
     */
    public function function(string $name, array $params, ?string $description = null, string $returns = 'string'): static
    {
        $this->assertCustomName($name, 'function');
        $this->functions[$name] = compact('description', 'params', 'returns');

        return $this;
    }

    /**
     * Declare a custom action.
     *
     * @param  array<string, string|array{type: string, description?: string}>  $params
     */
    public function action(string $name, array $params, ?string $description = null): static
    {
        $this->assertCustomName($name, 'action');
        $this->actions[$name] = compact('description', 'params');

        return $this;
    }

    public function toArray(): array
    {
        $this->validate();

        $components = $this->registry->all();
        $defs = [];
        $properties = [];
        $componentSpecs = [];

        foreach ($components as $name => $props) {
            $properties[$name] = ['$ref' => "#/\$defs/{$name}"];
            $defs[$name] = $this->objectSchema($props, fn ($prop) => $this->registry->propDescription($name, $prop), $this->registry->description($name));

            $spec = ['signature' => $this->signature($name, $props)];
            if (($description = $this->registry->description($name)) !== null) {
                $spec['description'] = $this->oneLine($description);
            }
            $componentSpecs[$name] = $spec;
        }

        $schema = [
            'properties' => $this->object($properties),
            '$defs' => $this->object($defs),
        ];

        $functionSchemas = [];
        $functionSpecs = [];
        foreach ($this->functions as $name => $fn) {
            $entry = $this->describe($fn['description']);
            $entry['params'] = $this->objectSchema($this->types($fn['params']), fn ($p) => $this->paramDescription($fn['params'], $p));
            $entry['returns'] = $this->typeNode($this->parse($fn['returns']));
            $functionSchemas[$name] = $entry;
            $functionSpecs[$name] = [
                'signature' => $this->signature($name, $this->types($fn['params']), ' → '.$this->tsType($this->parse($fn['returns']))),
            ] + $this->describe($fn['description'], true);
        }

        $actionSchemas = [];
        $actionSpecs = [];
        foreach ($this->actions as $name => $action) {
            $entry = $this->describe($action['description']);
            $entry['params'] = $this->objectSchema($this->types($action['params']), fn ($p) => $this->paramDescription($action['params'], $p));
            $actionSchemas[$name] = $entry;
            $actionSpecs[$name] = [
                'signature' => $this->signature($name, $this->types($action['params'])),
            ] + $this->describe($action['description'], true);
        }

        if ($functionSchemas !== []) {
            $schema['functions'] = $functionSchemas;
        }
        if ($actionSchemas !== []) {
            $schema['actions'] = $actionSchemas;
        }

        $spec = [];
        if ($this->id !== null) {
            $spec['id'] = $this->id;
        }
        if ($this->version !== null) {
            $spec['version'] = $this->version;
        }
        if ($this->root !== null) {
            $spec['root'] = $this->root;
        }

        $spec['schema'] = $schema;
        $spec['components'] = $this->object($componentSpecs);

        if ($this->groups !== []) {
            $spec['componentGroups'] = $this->groups;
        }
        if ($functionSpecs !== []) {
            $spec['functions'] = $functionSpecs;
        }
        if ($actionSpecs !== []) {
            $spec['actions'] = $actionSpecs;
        }

        return $spec;
    }

    /**
     * The validation schema alone (equivalent of upstream toJSONSchema()).
     */
    public function toJSONSchema(): array
    {
        return $this->toArray()['schema'];
    }

    public function toJson(bool $pretty = false): string
    {
        return json_encode(
            $this->toArray(),
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | ($pretty ? JSON_PRETTY_PRINT : 0),
        );
    }

    protected function validate(): void
    {
        $components = $this->registry->all();

        foreach (array_keys($components) as $name) {
            if (! preg_match('/^[A-Z][A-Za-z0-9]*$/', $name)) {
                throw new InvalidArgumentException("OpenUI component name [{$name}] must start with an uppercase letter.");
            }
            if (in_array($name, self::RESERVED_COMPONENTS, true)) {
                throw new InvalidArgumentException("OpenUI component name [{$name}] is reserved by OpenUI Lang.");
            }
        }

        if ($this->root !== null && ! isset($components[$this->root])) {
            throw new InvalidArgumentException("OpenUI spec root [{$this->root}] is not a registered component.");
        }

        foreach ($this->groups as $group) {
            foreach ($group['components'] as $name) {
                if (! isset($components[$name])) {
                    throw new InvalidArgumentException("OpenUI group [{$group['name']}] references unknown component [{$name}].");
                }
            }
        }
    }

    protected function assertCustomName(string $name, string $kind): void
    {
        if (! preg_match('/^[A-Z][A-Za-z0-9]*$/', $name)) {
            throw new InvalidArgumentException("OpenUI custom {$kind} name [{$name}] must start with an uppercase letter.");
        }
    }

    /**
     * @param  array<string, string|array>  $params
     * @return array<string, string>
     */
    protected function types(array $params): array
    {
        return array_map(fn ($p) => is_array($p) ? (string) ($p['type'] ?? 'string') : $p, $params);
    }

    protected function paramDescription(array $params, string $name): ?string
    {
        $p = $params[$name] ?? null;

        return is_array($p) ? ($p['description'] ?? null) : null;
    }

    /**
     * @param  array<string, string>  $props
     */
    protected function objectSchema(array $props, callable $propDescription, ?string $description = null): array
    {
        $schema = ['type' => 'object'] + $this->describe($description);
        $properties = [];
        $required = [];

        foreach ($props as $prop => $type) {
            $parsed = $this->parse($type);
            $node = (array) $this->typeNode($parsed);
            if (($d = $propDescription($prop)) !== null && $d !== '') {
                $node['description'] = $d;
            }
            $properties[$prop] = $node;
            if ($parsed['required']) {
                $required[] = $prop;
            }
        }

        $schema['properties'] = $this->object($properties);
        if ($required !== []) {
            $schema['required'] = $required;
        }

        return $schema;
    }

    protected function describe(?string $description, bool $oneLine = false): array
    {
        if ($description === null || $description === '') {
            return [];
        }

        return ['description' => $oneLine ? $this->oneLine($description) : $description];
    }

    protected function oneLine(string $text): string
    {
        return trim(preg_replace('/\s+/', ' ', $text));
    }

    /**
     * Empty arrays must encode as JSON objects.
     */
    protected function object(array $map): array|\stdClass
    {
        return $map === [] ? new \stdClass : $map;
    }

    protected function parse(string $type): array
    {
        $required = ! str_ends_with($type, '?');
        $base = rtrim($type, '?');

        if (str_starts_with($base, 'enum:')) {
            return ['kind' => 'enum', 'variants' => explode('|', substr($base, 5)), 'required' => $required];
        }

        if (str_ends_with($base, '[]')) {
            $inner = substr($base, 0, -2);
            if (in_array($inner, ['string', 'int', 'float', 'bool', 'array'], true)) {
                return ['kind' => 'array', 'items' => ['kind' => $inner], 'required' => $required];
            }

            return ['kind' => 'array', 'items' => ['kind' => 'component', 'name' => $inner], 'required' => $required];
        }

        return ['kind' => $base, 'required' => $required];
    }

    protected function typeNode(array $t): array|\stdClass
    {
        return match ($t['kind']) {
            'string' => ['type' => 'string'],
            'int' => ['type' => 'integer'],
            'float' => ['type' => 'number'],
            'bool' => ['type' => 'boolean'],
            'array' => isset($t['items'])
                ? ['type' => 'array', 'items' => $this->typeNode($t['items'])]
                : ['type' => 'array'],
            'enum' => ['type' => 'string', 'enum' => $t['variants']],
            'component' => $this->registry->has($t['name'])
                ? ['$ref' => "#/\$defs/{$t['name']}"]
                : new \stdClass,
            default => new \stdClass,
        };
    }

    protected function tsType(array $t): string
    {
        return match ($t['kind']) {
            'string' => 'string',
            'int', 'float' => 'number',
            'bool' => 'boolean',
            'array' => isset($t['items']) ? $this->tsType($t['items']).'[]' : 'any[]',
            'enum' => implode(' | ', array_map(fn ($v) => '"'.$v.'"', $t['variants'])),
            'component' => $this->registry->has($t['name']) ? $t['name'] : 'any',
            default => 'any',
        };
    }

    /**
     * @param  array<string, string>  $props
     */
    protected function signature(string $name, array $props, string $suffix = ''): string
    {
        $args = [];
        foreach ($props as $prop => $type) {
            $t = $this->parse($type);
            $args[] = $prop.($t['required'] ? '' : '?').': '.$this->tsType($t);
        }

        return $name.'('.implode(', ', $args).')'.$suffix;
    }
}
