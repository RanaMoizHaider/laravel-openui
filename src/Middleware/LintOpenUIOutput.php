<?php

namespace RMH\OpenUI\Middleware;

use Closure;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use RMH\OpenUI\Events\OpenUILintFailed;
use RMH\OpenUI\Facades\OpenUI;
use RMH\OpenUI\Support\Lint\LintResult;

/**
 * Laravel AI SDK middleware that lints the model's OpenUI Lang output.
 *
 * Disabled by default; enable with config('openui.lint.enabled').
 * On failure it logs, dispatches OpenUILintFailed and, when
 * config('openui.lint.retry') is true, re-runs the prompt once with the
 * error list appended (non-streaming responses only; streams are linted
 * after completion without a retry).
 *
 * On laravel/ai 1.x the middleware wraps each generation step and `$next`
 * returns a lazy StepResult, so output is linted (and logged / dispatched)
 * once the final step completes, but `retry` has no effect there.
 *
 *   public function middleware(): array
 *   {
 *       return [new InjectOpenUIPrompt, new LintOpenUIOutput];
 *   }
 */
class LintOpenUIOutput
{
    public function handle(object $prompt, Closure $next): mixed
    {
        $response = $next($prompt);

        if (! config('openui.enabled', true) || ! config('openui.lint.enabled', false)) {
            return $response;
        }

        if (is_object($response) && isset($response->text) && is_string($response->text)) {
            return $this->lintSync($prompt, $next, $response);
        }

        if (is_object($response) && method_exists($response, 'then')) {
            $response->then(function ($completed) use ($prompt): void {
                $text = is_object($completed) ? ($completed->text ?? null) : null;

                // laravel/ai 1.x runs middleware per generation step: skip steps that
                // still call tools (intermediate steps), lint only the final answer.
                if (! empty($completed->toolCalls ?? [])) {
                    return;
                }

                if (is_string($text) && $text !== '') {
                    $this->report($prompt, $text, OpenUI::lint($text), false);
                }
            });
        }

        return $response;
    }

    protected function lintSync(object $prompt, Closure $next, object $response): mixed
    {
        $strict = $this->strict();
        $result = OpenUI::lint($response->text);

        if ($result->passes($strict)) {
            return $response;
        }

        $retry = (bool) config('openui.lint.retry', false) && method_exists($prompt, 'append');
        $this->report($prompt, $response->text, $result, $retry);

        if (! $retry) {
            return $response;
        }

        $retryPrompt = $prompt->append(
            "Your previous OpenUI Lang output had problems:\n".$result->feedback($strict).
            "\n\nReturn the complete corrected OpenUI Lang program."
        );

        $second = $next($retryPrompt);

        if (is_object($second) && isset($second->text) && is_string($second->text)) {
            $secondResult = OpenUI::lint($second->text);
            if ($secondResult->fails($strict)) {
                $this->report($prompt, $second->text, $secondResult, false);
            }
        }

        return $second;
    }

    protected function report(object $prompt, string $output, LintResult $result, bool $retried): void
    {
        if ($result->passes($this->strict())) {
            return;
        }

        if (config('openui.lint.log', true)) {
            Log::channel(config('openui.lint.log_channel'))->warning('OpenUI output failed lint.', [
                'issues' => array_map(fn ($i) => (string) $i, $result->issues),
                'retried' => $retried,
            ]);
        }

        Event::dispatch(new OpenUILintFailed($output, $result, $prompt->agent ?? null, $retried));
    }

    protected function strict(): bool
    {
        return config('openui.lint.fail_on', 'error') === 'warning';
    }
}
