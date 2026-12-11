<?php

namespace RMH\OpenUI\Events;

use RMH\OpenUI\Support\Lint\LintResult;

/**
 * Dispatched when model output fails OpenUI linting.
 */
class OpenUILintFailed
{
    public function __construct(
        public readonly string $output,
        public readonly LintResult $result,
        public readonly ?object $agent = null,
        public readonly bool $retried = false,
    ) {}
}
