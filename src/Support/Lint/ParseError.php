<?php

namespace RMH\OpenUI\Support\Lint;

use RuntimeException;

/**
 * Carries the OpenUI source line in the inherited $line property.
 *
 * @internal
 */
final class ParseError extends RuntimeException
{
    public function __construct(string $message, int $sourceLine)
    {
        parent::__construct($message);

        $this->line = $sourceLine;
    }
}
