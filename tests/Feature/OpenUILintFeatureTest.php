<?php

namespace RMH\OpenUI\Tests\Feature;

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Orchestra\Testbench\TestCase;
use RMH\OpenUI\Events\OpenUILintFailed;
use RMH\OpenUI\Facades\OpenUI;
use RMH\OpenUI\Middleware\LintOpenUIOutput;
use RMH\OpenUI\OpenUIServiceProvider;

class OpenUILintFeatureTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [OpenUIServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('openui.components', [
            'Card' => ['title' => 'string', 'description' => 'string?'],
        ]);
        $app['config']->set('openui.cache.enabled', false);
        $app['config']->set('openui.lint.enabled', true);
    }

    public function test_facade_lint(): void
    {
        $this->assertTrue(OpenUI::lint('root = Card("x")')->passes());
        $this->assertTrue(OpenUI::lint('root = Nope("x")')->fails());
    }

    public function test_facade_lint_sees_runtime_components(): void
    {
        OpenUI::component('Badge', ['text' => 'string']);
        $this->assertTrue(OpenUI::lint('root = Badge("x")')->passes());
    }

    public function test_middleware_passes_valid_output_silently(): void
    {
        Event::fake();
        $response = (object) ['text' => 'root = Card("x")'];

        $out = (new LintOpenUIOutput)->handle(new \stdClass, fn () => $response);

        $this->assertSame($response, $out);
        Event::assertNotDispatched(OpenUILintFailed::class);
    }

    public function test_middleware_dispatches_event_and_logs_on_failure(): void
    {
        Event::fake();
        Log::shouldReceive('channel')->once()->with(null)->andReturnSelf();
        Log::shouldReceive('warning')->once();
        $response = (object) ['text' => 'root = Nope("x")'];

        $out = (new LintOpenUIOutput)->handle(new \stdClass, fn () => $response);

        $this->assertSame($response, $out);
        Event::assertDispatched(OpenUILintFailed::class, fn ($e) => $e->result->has('unknown-component') && ! $e->retried && $e->output === 'root = Nope("x")');
    }

    public function test_middleware_is_inert_when_disabled(): void
    {
        config(['openui.lint.enabled' => false]);
        Event::fake();

        (new LintOpenUIOutput)->handle(new \stdClass, fn () => (object) ['text' => 'garbage']);

        Event::assertNotDispatched(OpenUILintFailed::class);
    }

    public function test_retry_reruns_with_error_list_appended(): void
    {
        config(['openui.lint.retry' => true, 'openui.lint.log' => false]);
        Event::fake();

        $prompt = new class
        {
            public string $text = 'orig';

            public function append(string $more): object
            {
                $clone = clone $this;
                $clone->text .= $more;

                return $clone;
            }
        };

        $seen = [];
        $next = function ($p) use (&$seen) {
            $seen[] = $p->text;

            return (object) ['text' => count($seen) === 1 ? 'root = Nope("x")' : 'root = Card("fixed")'];
        };

        $out = (new LintOpenUIOutput)->handle($prompt, $next);

        $this->assertCount(2, $seen);
        $this->assertStringContainsString('unknown-component', $seen[1]);
        $this->assertSame('root = Card("fixed")', $out->text);
        Event::assertDispatched(OpenUILintFailed::class, fn ($e) => $e->retried);
        Event::assertDispatchedTimes(OpenUILintFailed::class, 1);
    }

    public function test_retry_only_happens_once_and_reports_second_failure(): void
    {
        config(['openui.lint.retry' => true, 'openui.lint.log' => false]);
        Event::fake();

        $prompt = new class
        {
            public function append(string $more): object
            {
                return $this;
            }
        };
        $calls = 0;
        $next = function () use (&$calls) {
            $calls++;

            return (object) ['text' => 'root = Nope("x")'];
        };

        (new LintOpenUIOutput)->handle($prompt, $next);

        $this->assertSame(2, $calls);
        Event::assertDispatchedTimes(OpenUILintFailed::class, 2);
    }

    public function test_streamed_responses_are_linted_via_then(): void
    {
        config(['openui.lint.log' => false]);
        Event::fake();

        $stream = new class
        {
            public $cb;

            public function then(callable $cb): static
            {
                $this->cb = $cb;

                return $this;
            }
        };

        (new LintOpenUIOutput)->handle(new \stdClass, fn () => $stream);
        ($stream->cb)((object) ['text' => 'root = Nope("x")']);

        Event::assertDispatched(OpenUILintFailed::class);
    }

    public function test_command_passes_for_valid_file(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'oui');
        file_put_contents($file, "```openui\nroot = Card(\"x\")\n```");

        $this->artisan('openui:lint', ['file' => $file])
            ->expectsOutputToContain('valid')
            ->assertExitCode(0);

        unlink($file);
    }

    public function test_command_fails_and_lists_issues(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'oui');
        file_put_contents($file, 'root = Nope("x")');

        $this->artisan('openui:lint', ['file' => $file])
            ->expectsOutputToContain('unknown-component')
            ->assertExitCode(1);

        unlink($file);
    }

    public function test_command_strict_fails_on_warnings(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'oui');
        file_put_contents($file, "u = Card(\"u\")\nroot = Card(\"x\")");

        $this->artisan('openui:lint', ['file' => $file])->assertExitCode(0);
        $this->artisan('openui:lint', ['file' => $file, '--strict' => true])->assertExitCode(1);

        unlink($file);
    }

    public function test_command_json_output(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'oui');
        file_put_contents($file, 'root = Nope("x")');

        $this->artisan('openui:lint', ['file' => $file, '--json' => true])
            ->expectsOutputToContain('"unknown-component"')
            ->assertExitCode(1);

        unlink($file);
    }

    public function test_command_missing_file(): void
    {
        $this->artisan('openui:lint', ['file' => '/nonexistent/file.txt'])->assertExitCode(1);
    }
}
