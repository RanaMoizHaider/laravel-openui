<?php

namespace RMH\OpenUI\Support\Lint;

/**
 * Lexer for OpenUI Lang. Never fails; unknown characters are skipped.
 *
 * Tokens are [type, value, line] where type is one of:
 * ident, state, fn, str, num, op, nl, eof. Newlines inside brackets are
 * dropped, so a 'nl' token always marks a depth-zero line break.
 */
final class Lexer
{
    private const TWO_CHAR = ['==', '!=', '>=', '<=', '&&', '||'];

    private const ONE_CHAR = '=><+-*/%!?:.,()[]{}';

    /** @var list<Issue> */
    public array $issues = [];

    /**
     * @return list<array{0:string,1:string,2:int}>
     */
    public function tokenize(string $src): array
    {
        $tokens = [];
        $len = strlen($src);
        $i = 0;
        $line = 1;
        $depth = 0;

        while ($i < $len) {
            $c = $src[$i];

            if ($c === "\n") {
                if ($depth === 0) {
                    $tokens[] = ['nl', "\n", $line];
                }
                $line++;
                $i++;

                continue;
            }

            if ($c === ' ' || $c === "\t" || $c === "\r") {
                $i++;

                continue;
            }

            if ($c === '#' || ($c === '/' && ($src[$i + 1] ?? '') === '/')) {
                while ($i < $len && $src[$i] !== "\n") {
                    $i++;
                }

                continue;
            }

            if ($c === '"' || $c === "'") {
                $startLine = $line;
                [$value, $i, $terminated] = $this->readString($src, $i, $line);
                if (! $terminated) {
                    $this->issues[] = new Issue('unterminated-string', 'String literal is never closed.', Issue::ERROR, $startLine);
                }
                $tokens[] = ['str', $value, $startLine];

                continue;
            }

            $prev = $tokens === [] ? null : $tokens[count($tokens) - 1];
            $prevIsValue = $prev !== null && (
                in_array($prev[0], ['str', 'num', 'ident', 'state'], true)
                || ($prev[0] === 'op' && in_array($prev[1], [')', ']'], true))
            );

            if (preg_match('/\G-?[0-9]+(\.[0-9]+)?([eE][+-]?[0-9]+)?/', $src, $m, 0, $i)
                && ($c !== '-' || ! $prevIsValue)) {
                $tokens[] = ['num', $m[0], $line];
                $i += strlen($m[0]);

                continue;
            }

            if (preg_match('/\G([$@]?)([A-Za-z_][A-Za-z0-9_]*)/', $src, $m, 0, $i)) {
                $type = match ($m[1]) {
                    '$' => 'state',
                    '@' => 'fn',
                    default => 'ident',
                };
                $tokens[] = [$type, $m[2], $line];
                $i += strlen($m[0]);

                continue;
            }

            $two = substr($src, $i, 2);
            if (in_array($two, self::TWO_CHAR, true)) {
                $tokens[] = ['op', $two, $line];
                $i += 2;

                continue;
            }

            if ($c === '&' || $c === '|') {
                $tokens[] = ['op', $c.$c, $line];
                $i++;

                continue;
            }

            if (str_contains(self::ONE_CHAR, $c)) {
                if (in_array($c, ['(', '[', '{'], true)) {
                    $depth++;
                } elseif (in_array($c, [')', ']', '}'], true)) {
                    $depth = max(0, $depth - 1);
                }
                $tokens[] = ['op', $c, $line];
            }

            $i++;
        }

        $tokens[] = ['eof', '', $line];

        return $tokens;
    }

    /**
     * @return array{0:string,1:int,2:bool}
     */
    private function readString(string $src, int $i, int &$line): array
    {
        $quote = $src[$i];
        $len = strlen($src);
        $i++;
        $out = '';

        while ($i < $len) {
            $c = $src[$i];

            if ($c === $quote) {
                return [$out, $i + 1, true];
            }

            if ($c === '\\' && $i + 1 < $len) {
                $out .= $src[$i + 1];
                $i += 2;

                continue;
            }

            if ($c === "\n") {
                $line++;
            }
            $out .= $c;
            $i++;
        }

        return [$out, $i, false];
    }
}
