<?php

namespace RMH\OpenUI\Support\Lint;

/**
 * A single problem found in OpenUI Lang output.
 */
final class Issue
{
    public const ERROR = 'error';

    public const WARNING = 'warning';

    public function __construct(
        public readonly string $code,
        public readonly string $message,
        public readonly string $severity = self::ERROR,
        public readonly ?int $line = null,
        public readonly ?string $statement = null,
        public readonly ?string $component = null,
    ) {}

    public function isError(): bool
    {
        return $this->severity === self::ERROR;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'code' => $this->code,
            'severity' => $this->severity,
            'message' => $this->message,
            'line' => $this->line,
            'statement' => $this->statement,
            'component' => $this->component,
        ];
    }

    public function __toString(): string
    {
        $where = $this->line !== null ? "line {$this->line}: " : '';

        return "{$where}[{$this->code}] {$this->message}";
    }
}
