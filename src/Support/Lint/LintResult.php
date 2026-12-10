<?php

namespace RMH\OpenUI\Support\Lint;

/**
 * The outcome of linting a piece of model output.
 */
final class LintResult
{
    /**
     * @param  list<Issue>  $issues
     */
    public function __construct(
        public readonly string $program,
        public readonly array $issues,
    ) {}

    /**
     * @return list<Issue>
     */
    public function errors(): array
    {
        return array_values(array_filter($this->issues, fn (Issue $i) => $i->isError()));
    }

    /**
     * @return list<Issue>
     */
    public function warnings(): array
    {
        return array_values(array_filter($this->issues, fn (Issue $i) => ! $i->isError()));
    }

    public function hasErrors(): bool
    {
        return $this->errors() !== [];
    }

    public function hasWarnings(): bool
    {
        return $this->warnings() !== [];
    }

    /**
     * True when there are no errors (warnings are tolerated unless $strict).
     */
    public function passes(bool $strict = false): bool
    {
        return $strict ? $this->issues === [] : ! $this->hasErrors();
    }

    public function fails(bool $strict = false): bool
    {
        return ! $this->passes($strict);
    }

    /**
     * Whether any issue carries the given code.
     */
    public function has(string $code): bool
    {
        foreach ($this->issues as $issue) {
            if ($issue->code === $code) {
                return true;
            }
        }

        return false;
    }

    /**
     * Human/LLM readable bullet list of the issues, for retry prompts.
     */
    public function feedback(bool $strict = false): string
    {
        $issues = $strict ? $this->issues : $this->errors();

        return implode("\n", array_map(fn (Issue $i) => '- '.$i, $issues));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'passes' => $this->passes(),
            'errors' => count($this->errors()),
            'warnings' => count($this->warnings()),
            'issues' => array_map(fn (Issue $i) => $i->toArray(), $this->issues),
        ];
    }
}
