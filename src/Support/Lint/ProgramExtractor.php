<?php

namespace RMH\OpenUI\Support\Lint;

/**
 * Pulls the OpenUI Lang program out of raw model output (markdown fences,
 * host marker lines, prose). Lines that are not part of the program are
 * blanked rather than removed, so line numbers match the original text.
 *
 * Simplification vs. the upstream spec: a fence line inside a multi-line
 * double-quoted string is not shielded.
 */
final class ProgramExtractor
{
    private const STATEMENT_START = '/^\s*[$A-Za-z_][A-Za-z0-9_]*\s*=(?!=)/';

    public function extract(string $text): string
    {
        $lines = preg_split('/\R/', $text) ?: [''];

        if (! preg_grep('/^\s*```/', $lines)) {
            return implode("\n", array_map(
                fn (string $l) => str_starts_with(ltrim($l), ']]>openui:') ? '' : $l,
                $lines,
            ));
        }

        $inside = array_fill(0, count($lines), '');
        $outside = array_fill(0, count($lines), '');
        $block = 0;
        $open = false;
        $skip = false;
        $firstCode = null;

        foreach ($lines as $i => $line) {
            $code = null;

            if (preg_match('/^\s*```(.*)$/', $line, $m)) {
                if ($open) {
                    $open = false;

                    continue;
                }

                if (str_contains($m[1], '```')) {
                    $outside[$i] = $line; // inline code, not a fence

                    continue;
                }

                preg_match('/^\s*([A-Za-z0-9_-]*)(.*)$/', $m[1], $t);
                $open = true;
                $block++;
                $skip = $t[1] === 'openui-js';
                $code = trim($t[2]) !== '' ? $t[2] : null;
            } elseif ($open) {
                $code = $line;
            } else {
                $outside[$i] = $line;
            }

            if ($code === null || $skip) {
                continue;
            }

            $inside[$i] = $code;
            $trim = ltrim($code);
            if ($block === 1 && $firstCode === null && $trim !== '' && ! str_starts_with($trim, '//') && ! str_starts_with($trim, '#')) {
                $firstCode = $code;
            }
        }

        $startsStatement = $firstCode !== null && preg_match(self::STATEMENT_START, $firstCode) === 1;

        if (! $startsStatement && preg_grep(self::STATEMENT_START, $outside)) {
            return implode("\n", $outside);
        }

        return implode("\n", $inside);
    }
}
