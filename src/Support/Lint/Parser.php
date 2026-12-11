<?php

namespace RMH\OpenUI\Support\Lint;

/**
 * Recursive-descent parser for OpenUI Lang statements.
 *
 * Expression nodes are arrays with a 'k' (kind) and 'line':
 *  str, num, bool, null, ref, arr, obj, call, unary, binary, ternary,
 *  member, index, assign.
 * Statements: ['name', 'line', 'expr'].
 */
final class Parser
{
    /** @var list<array{0:string,1:string,2:int}> */
    private array $t = [];

    private int $p = 0;

    /** @var list<Issue> */
    public array $issues = [];

    /**
     * @param  list<array{0:string,1:string,2:int}>  $tokens
     * @return list<array{name:string,line:int,expr:array<string,mixed>}>
     */
    public function parse(array $tokens): array
    {
        $this->t = $tokens;
        $this->p = 0;
        $statements = [];

        while (true) {
            $this->skipNewlines();
            if ($this->peek()[0] === 'eof') {
                break;
            }

            $head = $this->peek();
            $next = $this->t[$this->p + 1] ?? ['eof', '', 0];
            $isStatement = in_array($head[0], ['ident', 'state'], true) && $next[0] === 'op' && $next[1] === '=';

            if (! $isStatement) {
                $this->issues[] = new Issue('skipped-line', 'Line is not a "name = expression" statement and was ignored.', Issue::WARNING, $head[2]);
                $this->skipLine();

                continue;
            }

            $name = ($head[0] === 'state' ? '$' : '').$head[1];
            $this->p += 2;

            try {
                $expr = $this->expression();
                $statements[] = ['name' => $name, 'line' => $head[2], 'expr' => $expr];

                $after = $this->peek();
                if (! in_array($after[0], ['nl', 'eof'], true)) {
                    $this->issues[] = new Issue('trailing-tokens', "Unexpected \"{$after[1]}\" after a complete expression.", Issue::WARNING, $after[2], $name);
                    $this->skipLine();
                }
            } catch (ParseError $e) {
                $this->issues[] = new Issue('syntax-error', $e->getMessage(), Issue::ERROR, $e->getLine(), $name);
                $this->skipLine();
            }
        }

        return $statements;
    }

    private function peek(): array
    {
        return $this->t[$this->p];
    }

    private function advance(): array
    {
        $tok = $this->t[$this->p];
        if ($tok[0] !== 'eof') {
            $this->p++;
        }

        return $tok;
    }

    private function isOp(string $v): bool
    {
        $tok = $this->peek();

        return $tok[0] === 'op' && $tok[1] === $v;
    }

    private function skipNewlines(): void
    {
        while ($this->peek()[0] === 'nl') {
            $this->p++;
        }
    }

    private function skipLine(): void
    {
        while (! in_array($this->peek()[0], ['nl', 'eof'], true)) {
            $this->p++;
        }
    }

    /**
     * @param  array{0:string,1:string,2:int}  $tok
     */
    private function describe(array $tok): string
    {
        return match ($tok[0]) {
            'eof' => 'end of input',
            'nl' => 'end of line',
            default => "\"{$tok[1]}\"",
        };
    }

    private function expect(string $op): void
    {
        if (! $this->isOp($op)) {
            $tok = $this->peek();
            $found = $this->describe($tok);
            throw new ParseError("Expected \"{$op}\" but found {$found}.", $tok[2]);
        }
        $this->p++;
    }

    private function expression(): array
    {
        return $this->ternary();
    }

    private function ternary(): array
    {
        $cond = $this->binary(0);

        // a "?" on the next line continues the statement
        $save = $this->p;
        $this->skipNewlines();
        if (! $this->isOp('?')) {
            $this->p = $save;

            return $cond;
        }

        $line = $this->advance()[2];
        $this->skipNewlines();
        $then = $this->ternary();
        $this->skipNewlines();
        $this->expect(':');
        $this->skipNewlines();
        $else = $this->ternary();

        return ['k' => 'ternary', 'line' => $line, 'cond' => $cond, 'then' => $then, 'else' => $else];
    }

    private const LEVELS = [
        ['||'],
        ['&&'],
        ['==', '!='],
        ['>', '<', '>=', '<='],
        ['+', '-'],
        ['*', '/', '%'],
    ];

    private function binary(int $level): array
    {
        if ($level >= count(self::LEVELS)) {
            return $this->unary();
        }

        $left = $this->binary($level + 1);

        while ($this->peek()[0] === 'op' && in_array($this->peek()[1], self::LEVELS[$level], true)) {
            $op = $this->advance();
            $right = $this->binary($level + 1);
            $left = ['k' => 'binary', 'line' => $op[2], 'op' => $op[1], 'left' => $left, 'right' => $right];
        }

        return $left;
    }

    private function unary(): array
    {
        if ($this->isOp('!') || $this->isOp('-')) {
            $op = $this->advance();

            return ['k' => 'unary', 'line' => $op[2], 'op' => $op[1], 'operand' => $this->unary()];
        }

        return $this->postfix();
    }

    private function postfix(): array
    {
        $node = $this->primary();

        while (true) {
            if ($this->isOp('.')) {
                $dot = $this->advance();
                $field = $this->advance();
                if (! in_array($field[0], ['ident', 'str', 'num', 'state', 'fn'], true)) {
                    throw new ParseError('Expected a field name after ".".', $dot[2]);
                }
                $node = ['k' => 'member', 'line' => $dot[2], 'object' => $node, 'field' => $field[1]];
            } elseif ($this->isOp('[')) {
                $br = $this->advance();
                $index = $this->expression();
                $this->expect(']');
                $node = ['k' => 'index', 'line' => $br[2], 'object' => $node, 'index' => $index];
            } else {
                return $node;
            }
        }
    }

    private function primary(): array
    {
        $tok = $this->advance();
        [$type, $value, $line] = $tok;

        switch ($type) {
            case 'str':
                return ['k' => 'str', 'line' => $line, 'value' => $value];
            case 'num':
                return ['k' => 'num', 'line' => $line, 'value' => $value + 0];
            case 'ident':
                if ($value === 'true' || $value === 'false') {
                    return ['k' => 'bool', 'line' => $line, 'value' => $value === 'true'];
                }
                if ($value === 'null') {
                    return ['k' => 'null', 'line' => $line];
                }
                if ($this->isOp('(')) {
                    return $this->call($value, false, $line);
                }

                return ['k' => 'ref', 'line' => $line, 'name' => $value];
            case 'fn':
                if (! $this->isOp('(')) {
                    throw new ParseError("Function \"@{$value}\" must be called with parentheses.", $line);
                }

                return $this->call($value, true, $line);
            case 'state':
                if ($this->isOp('=')) {
                    $this->advance();

                    return ['k' => 'assign', 'line' => $line, 'name' => '$'.$value, 'value' => $this->expression()];
                }

                return ['k' => 'ref', 'line' => $line, 'name' => '$'.$value];
            case 'op':
                if ($value === '(') {
                    $inner = $this->expression();
                    $this->expect(')');

                    return $inner;
                }
                if ($value === '[') {
                    return ['k' => 'arr', 'line' => $line, 'items' => $this->list(']')];
                }
                if ($value === '{') {
                    return $this->object($line);
                }
        }

        $found = $this->describe($tok);
        throw new ParseError("Unexpected {$found}; expected an expression.", $line);
    }

    private function call(string $name, bool $isFn, int $line): array
    {
        $this->expect('(');

        return ['k' => 'call', 'line' => $line, 'name' => $name, 'fn' => $isFn, 'args' => $this->list(')')];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function list(string $close): array
    {
        $items = [];

        while (true) {
            if ($this->isOp(',')) {
                $this->advance();

                continue;
            }
            if ($this->isOp($close)) {
                $this->advance();

                return $items;
            }
            if ($this->peek()[0] === 'eof') {
                throw new ParseError("Missing closing \"{$close}\".", $this->peek()[2]);
            }
            $items[] = $this->expression();
        }
    }

    private function object(int $line): array
    {
        $entries = [];

        while (true) {
            if ($this->isOp(',')) {
                $this->advance();

                continue;
            }
            if ($this->isOp('}')) {
                $this->advance();

                return ['k' => 'obj', 'line' => $line, 'entries' => $entries];
            }

            $key = $this->advance();
            if ($key[0] === 'eof') {
                throw new ParseError('Missing closing "}".', $key[2]);
            }
            $this->expect(':');
            $entries[] = ['key' => $key[1], 'value' => $this->expression()];
        }
    }
}
