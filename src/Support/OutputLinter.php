<?php

namespace RMH\OpenUI\Support;

use RMH\OpenUI\Support\Lint\Issue;
use RMH\OpenUI\Support\Lint\Lexer;
use RMH\OpenUI\Support\Lint\LintResult;
use RMH\OpenUI\Support\Lint\Parser;
use RMH\OpenUI\Support\Lint\ProgramExtractor;

/**
 * Validates model output against the registered component library.
 *
 * A lightweight, PHP-side alternative to the JS Autofix service: it does not
 * repair anything, it reports structured issues (unknown components,
 * argument count, required props, enum values, unresolved references,
 * missing `root`, ...) that you can log or feed back to the model.
 */
class OutputLinter
{
    /** Built-in functions and actions callable with "@". */
    public const BUILTINS = [
        'Count', 'First', 'Last', 'Sum', 'Avg', 'Min', 'Max', 'Filter', 'Sort', 'Round', 'Abs', 'Floor', 'Ceil', 'Each',
        'Set', 'Reset', 'Run', 'ToAssistant', 'OpenUrl',
    ];

    private const RESERVED_CALLS = ['Query', 'Mutation', 'Action'];

    /** @var list<Issue> */
    private array $issues = [];

    /** @var array<string, array{name:string,line:int,expr:array<string,mixed>}> */
    private array $defs = [];

    /**
     * @param  list<string>  $extraFunctions  Custom "@" functions that should not raise warnings.
     */
    public function __construct(
        protected ComponentRegistry $registry,
        protected array $extraFunctions = [],
    ) {}

    public function lint(string $output): LintResult
    {
        $this->issues = [];
        $this->defs = [];

        $program = (new ProgramExtractor)->extract($output);

        $lexer = new Lexer;
        $tokens = $lexer->tokenize($program);
        $parser = new Parser;
        $statements = $parser->parse($tokens);

        $this->issues = [...$lexer->issues, ...$parser->issues];

        if (trim($program) === '') {
            return new LintResult($program, [new Issue('empty-output', 'The output contains no OpenUI Lang program.')]);
        }

        foreach ($statements as $s) {
            if (isset($this->defs[$s['name']])) {
                $this->add('duplicate-statement', "\"{$s['name']}\" is defined more than once; the later definition wins.", Issue::WARNING, $s['line'], $s['name']);
            }
            $this->defs[$s['name']] = $s;
        }

        foreach ($statements as $s) {
            $this->checkStatement($s);
        }

        $this->checkEntry($statements);

        usort($this->issues, fn (Issue $a, Issue $b) => ($a->line ?? PHP_INT_MAX) <=> ($b->line ?? PHP_INT_MAX));

        return new LintResult($program, $this->issues);
    }

    /**
     * @param  array{name:string,line:int,expr:array<string,mixed>}  $s
     */
    private function checkStatement(array $s): void
    {
        $expr = $s['expr'];
        $wholeRhs = $expr['k'] === 'call' && ! $expr['fn'] && in_array($expr['name'], ['Query', 'Mutation'], true);

        if ($wholeRhs) {
            foreach ($expr['args'] as $arg) {
                $this->walk($arg, $s, false);
            }

            return;
        }

        $this->walk($expr, $s, false);
    }

    /**
     * @param  array<string, mixed>  $n
     * @param  array{name:string,line:int,expr:array<string,mixed>}  $s
     */
    private function walk(array $n, array $s, bool $valuePos): void
    {
        switch ($n['k']) {
            case 'call':
                $this->checkCall($n, $s, $valuePos);
                foreach ($n['args'] as $arg) {
                    $this->walk($arg, $s, true);
                }
                break;
            case 'arr':
                foreach ($n['items'] as $item) {
                    $this->walk($item, $s, true);
                }
                break;
            case 'obj':
                foreach ($n['entries'] as $e) {
                    $this->walk($e['value'], $s, false);
                }
                break;
            case 'unary':
                $this->walk($n['operand'], $s, false);
                break;
            case 'binary':
                $this->walk($n['left'], $s, false);
                $this->walk($n['right'], $s, false);
                break;
            case 'ternary':
                $this->walk($n['cond'], $s, false);
                $this->walk($n['then'], $s, false);
                $this->walk($n['else'], $s, false);
                break;
            case 'member':
                $this->walk($n['object'], $s, false);
                break;
            case 'index':
                $this->walk($n['object'], $s, false);
                $this->walk($n['index'], $s, false);
                break;
            case 'assign':
                $this->walk($n['value'], $s, false);
                break;
            case 'ref':
                $this->checkRef($n, $s);
                break;
        }
    }

    /**
     * @param  array<string, mixed>  $n
     * @param  array{name:string,line:int,expr:array<string,mixed>}  $s
     */
    private function checkRef(array $n, array $s): void
    {
        $name = $n['name'];

        if (isset($this->defs[$name])) {
            return;
        }

        if (str_starts_with($name, '$')) {
            // State is created on first use at runtime; flag it as a hint only.
            $this->add('undeclared-state', "State variable \"{$name}\" is used but never declared with \"{$name} = default\".", Issue::WARNING, $n['line'], $s['name']);

            return;
        }

        $hint = in_array(ucfirst($name), self::BUILTINS, true) ? ' Did you mean "@'.ucfirst($name).'(...)"?' : '';
        $this->add('unresolved-reference', "Reference \"{$name}\" does not match any statement.{$hint}", Issue::ERROR, $n['line'], $s['name']);
    }

    /**
     * @param  array<string, mixed>  $n
     * @param  array{name:string,line:int,expr:array<string,mixed>}  $s
     */
    private function checkCall(array $n, array $s, bool $valuePos): void
    {
        $name = $n['name'];

        if ($n['fn']) {
            if (! in_array($name, self::BUILTINS, true) && ! in_array($name, $this->extraFunctions, true)) {
                $this->add('unknown-function', "Function \"@{$name}\" is not a built-in; ignore this if it is a custom function.", Issue::WARNING, $n['line'], $s['name']);
            }

            return;
        }

        if (in_array($name, ['Query', 'Mutation'], true)) {
            $isWhole = $s['expr'] === $n;
            if (! $isWhole && $valuePos) {
                $this->add('inline-reserved', "\"{$name}(...)\" is only valid as the whole right side of a statement.", Issue::ERROR, $n['line'], $s['name']);
            }

            return;
        }

        if (in_array($name, self::RESERVED_CALLS, true)) {
            return;
        }

        if (! $this->registry->has($name)) {
            $this->unknownComponent($n, $s);

            return;
        }

        $this->checkArguments($n, $s);
    }

    /**
     * @param  array<string, mixed>  $n
     * @param  array{name:string,line:int,expr:array<string,mixed>}  $s
     */
    private function unknownComponent(array $n, array $s): void
    {
        $name = $n['name'];

        if (in_array($name, self::BUILTINS, true)) {
            $this->add('unknown-component', "\"{$name}\" is a built-in function; call it as \"@{$name}(...)\".", Issue::ERROR, $n['line'], $s['name'], $name);

            return;
        }

        $best = null;
        $bestDistance = 3;
        foreach (array_keys($this->registry->all()) as $candidate) {
            $d = levenshtein(strtolower($name), strtolower($candidate));
            if ($d < $bestDistance) {
                $best = $candidate;
                $bestDistance = $d;
            }
        }

        $hint = $best !== null ? " Did you mean \"{$best}\"?" : '';
        $this->add('unknown-component', "Component \"{$name}\" is not registered.{$hint}", Issue::ERROR, $n['line'], $s['name'], $name);
    }

    /**
     * @param  array<string, mixed>  $n
     * @param  array{name:string,line:int,expr:array<string,mixed>}  $s
     */
    private function checkArguments(array $n, array $s): void
    {
        $name = $n['name'];
        $props = $this->registry->get($name);
        $keys = array_keys($props);
        $args = $n['args'];

        if (count($args) > count($keys)) {
            $this->add(
                'too-many-args',
                "{$name} takes at most ".count($keys).' positional argument(s) ('.implode(', ', $keys).') but received '.count($args).'.',
                Issue::ERROR, $n['line'], $s['name'], $name,
            );
        }

        foreach ($keys as $i => $prop) {
            $type = $props[$prop];
            $arg = $args[$i] ?? null;
            $position = $i + 1;

            if ($arg === null || $arg['k'] === 'null') {
                if (! str_ends_with($type, '?')) {
                    $this->add(
                        'missing-required',
                        "{$name} is missing required prop \"{$prop}\" (argument {$position}, {$this->describeType($type)}).",
                        Issue::ERROR, $n['line'], $s['name'], $name,
                    );
                }

                continue;
            }

            $this->checkType($arg, $type, "{$name} argument {$position} (\"{$prop}\")", $s, $name);
        }
    }

    private function describeType(string $type): string
    {
        return rtrim($type, '?');
    }

    /**
     * @param  array<string, mixed>  $arg
     * @param  array{name:string,line:int,expr:array<string,mixed>}  $s
     */
    private function checkType(array $arg, string $type, string $where, array $s, string $component): void
    {
        $base = rtrim($type, '?');
        $node = $this->resolve($arg);
        $kind = $this->kindOf($node);

        if ($kind === null) {
            return; // computed / unknown at lint time
        }

        if (str_starts_with($base, 'enum:')) {
            $variants = explode('|', substr($base, 5));
            if ($kind !== 'str' || ! in_array($node['value'], $variants, true)) {
                $given = $kind === 'str' ? "\"{$node['value']}\"" : "a {$kind}";
                $this->add('invalid-enum', "{$where} must be one of ".implode(', ', $variants).", got {$given}.", Issue::ERROR, $arg['line'], $s['name'], $component);
            }

            return;
        }

        if (str_ends_with($base, '[]')) {
            $inner = substr($base, 0, -2);
            if ($kind !== 'arr') {
                $this->mismatch($where, $base, $kind, $arg, $s, $component);

                return;
            }
            foreach ($node['items'] as $item) {
                $this->checkElement($item, $inner, $where, $s, $component);
            }

            return;
        }

        $ok = match ($base) {
            'string' => $kind === 'str',
            'int' => $kind === 'num' && (float) (int) $node['value'] === (float) $node['value'],
            'float' => $kind === 'num',
            'bool' => $kind === 'bool',
            'array' => $kind === 'arr',
            default => true,
        };

        if ($ok) {
            return;
        }

        // Numbers/bools for string props are common and mostly harmless.
        $severity = $base === 'string' && in_array($kind, ['num', 'bool'], true) ? Issue::WARNING : Issue::ERROR;
        $this->mismatch($where, $base, $kind, $arg, $s, $component, $severity);
    }

    /**
     * @param  array<string, mixed>  $item
     * @param  array{name:string,line:int,expr:array<string,mixed>}  $s
     */
    private function checkElement(array $item, string $inner, string $where, array $s, string $component): void
    {
        $node = $this->resolve($item);
        $kind = $this->kindOf($node);

        if ($kind === null || $kind === 'null') {
            return;
        }

        if (preg_match('/^[A-Z]/', $inner) && ! in_array($inner, ['string', 'int', 'float', 'bool', 'array'], true)) {
            if ($kind === 'call:'.$inner) {
                return;
            }
            $found = str_starts_with($kind, 'call:') ? substr($kind, 5) : "a {$kind}";
            $this->add('wrong-component', "{$where} expects {$inner} elements, got {$found}.", Issue::ERROR, $item['line'], $s['name'], $component);

            return;
        }

        $ok = match ($inner) {
            'string' => $kind === 'str',
            'int' => $kind === 'num' && (float) (int) $node['value'] === (float) $node['value'],
            'float' => $kind === 'num',
            'bool' => $kind === 'bool',
            'array' => $kind === 'arr',
            default => true,
        };

        if (! $ok) {
            $this->mismatch($where, "{$inner}[]", $kind, $item, $s, $component);
        }
    }

    /**
     * @param  array<string, mixed>  $at
     * @param  array{name:string,line:int,expr:array<string,mixed>}  $s
     */
    private function mismatch(string $where, string $expected, string $kind, array $at, array $s, string $component, string $severity = Issue::ERROR): void
    {
        $given = str_starts_with($kind, 'call:') ? substr($kind, 5).' component' : $kind;
        $this->add('type-mismatch', "{$where} expects {$expected}, got {$given}.", $severity, $at['line'], $s['name'], $component);
    }

    /**
     * Follow a bare reference to its defining statement (a few hops).
     *
     * @param  array<string, mixed>  $node
     * @return array<string, mixed>
     */
    private function resolve(array $node): array
    {
        for ($i = 0; $i < 5 && $node['k'] === 'ref' && isset($this->defs[$node['name']]); $i++) {
            $node = $this->defs[$node['name']]['expr'];
        }

        return $node;
    }

    /**
     * @param  array<string, mixed>  $node
     */
    private function kindOf(array $node): ?string
    {
        return match ($node['k']) {
            'str', 'num', 'bool', 'null', 'arr' => $node['k'],
            'obj' => 'object',
            'call' => $node['fn'] || ! $this->registry->has($node['name']) ? null : 'call:'.$node['name'],
            default => null,
        };
    }

    /**
     * @param  list<array{name:string,line:int,expr:array<string,mixed>}>  $statements
     */
    private function checkEntry(array $statements): void
    {
        if ($statements === []) {
            $this->add('no-program', 'No "name = expression" statements were found in the output.', Issue::ERROR);

            return;
        }

        if (! isset($this->defs['root'])) {
            $this->add('missing-root', 'There is no "root = ..." statement, so nothing will render.', Issue::ERROR);

            return;
        }

        $root = $this->resolve($this->defs['root']['expr']);
        if (in_array($root['k'], ['str', 'num', 'bool', 'null', 'arr', 'obj'], true)) {
            $this->add('root-not-component', 'The value of "root" must be a component.', Issue::ERROR, $this->defs['root']['line'], 'root');
        }

        // Reachability: statements nobody uses (state/query/mutation always count as roots).
        $seen = [];
        $queue = ['root'];
        foreach ($this->defs as $name => $def) {
            if ($this->isSideEffectStatement($def)) {
                $queue[] = $name;
            }
        }

        while ($queue) {
            $name = array_pop($queue);
            if (isset($seen[$name]) || ! isset($this->defs[$name])) {
                continue;
            }
            $seen[$name] = true;
            foreach ($this->refsIn($this->defs[$name]['expr']) as $ref) {
                $queue[] = $ref;
            }
        }

        foreach ($this->defs as $name => $def) {
            if (! isset($seen[$name])) {
                $this->add('orphan-statement', "\"{$name}\" is never referenced from \"root\" and will not render.", Issue::WARNING, $def['line'], $name);
            }
        }
    }

    /**
     * @param  array{name:string,line:int,expr:array<string,mixed>}  $def
     */
    private function isSideEffectStatement(array $def): bool
    {
        $e = $def['expr'];

        return str_starts_with($def['name'], '$')
            || ($e['k'] === 'call' && ! $e['fn'] && in_array($e['name'], ['Query', 'Mutation'], true));
    }

    /**
     * @param  array<string, mixed>  $n
     * @return list<string>
     */
    private function refsIn(array $n): array
    {
        $refs = [];

        $visit = function (array $node) use (&$visit, &$refs): void {
            switch ($node['k']) {
                case 'ref':
                    $refs[] = $node['name'];
                    break;
                case 'call':
                    array_walk($node['args'], $visit);
                    break;
                case 'arr':
                    array_walk($node['items'], $visit);
                    break;
                case 'obj':
                    foreach ($node['entries'] as $e) {
                        $visit($e['value']);
                    }
                    break;
                case 'unary':
                    $visit($node['operand']);
                    break;
                case 'binary':
                    $visit($node['left']);
                    $visit($node['right']);
                    break;
                case 'ternary':
                    $visit($node['cond']);
                    $visit($node['then']);
                    $visit($node['else']);
                    break;
                case 'member':
                    $visit($node['object']);
                    break;
                case 'index':
                    $visit($node['object']);
                    $visit($node['index']);
                    break;
                case 'assign':
                    $refs[] = $node['name'];
                    $visit($node['value']);
                    break;
            }
        };

        $visit($n);

        return $refs;
    }

    private function add(string $code, string $message, string $severity, ?int $line = null, ?string $statement = null, ?string $component = null): void
    {
        $this->issues[] = new Issue($code, $message, $severity, $line, $statement, $component);
    }
}
