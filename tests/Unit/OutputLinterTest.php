<?php

namespace RMH\OpenUI\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RMH\OpenUI\Support\ComponentRegistry;
use RMH\OpenUI\Support\Lint\ProgramExtractor;
use RMH\OpenUI\Support\OutputLinter;

class OutputLinterTest extends TestCase
{
    private OutputLinter $linter;

    protected function setUp(): void
    {
        parent::setUp();

        $registry = (new ComponentRegistry)->registerMany([
            'Card' => ['title' => 'string', 'description' => 'string?', 'badge' => 'string?'],
            'Stack' => ['children' => 'Card[]'],
            'Alert' => ['type' => 'enum:info|success|warning|error', 'title' => 'string'],
            'Stat' => ['label' => 'string', 'value' => 'string', 'trend' => 'enum:up|down|neutral?'],
            'Counter' => ['count' => 'int', 'ratio' => 'float?', 'on' => 'bool?', 'tags' => 'string[]?', 'meta' => 'array?'],
        ]);
        $this->linter = new OutputLinter($registry);
    }

    private function codes(string $out): array
    {
        return array_map(fn ($i) => $i->code, $this->linter->lint($out)->issues);
    }

    public function test_valid_program_passes(): void
    {
        $r = $this->linter->lint("a = Card(\"Hi\", \"Desc\")\nroot = Stack([a, Card(\"Two\")])");

        $this->assertTrue($r->passes());
        $this->assertSame([], $r->issues);
    }

    public function test_empty_output(): void
    {
        $this->assertSame(['empty-output'], $this->codes("  \n"));
    }

    public function test_prose_only_has_no_program(): void
    {
        $codes = $this->codes('Sorry, I cannot help with that.');
        $this->assertContains('no-program', $codes);
        $this->assertContains('skipped-line', $codes);
    }

    public function test_missing_root(): void
    {
        $this->assertContains('missing-root', $this->codes('a = Card("x")'));
    }

    public function test_unknown_component_with_suggestion(): void
    {
        $r = $this->linter->lint('root = Cart("x")');
        $this->assertTrue($r->has('unknown-component'));
        $this->assertStringContainsString('Did you mean "Card"', $r->issues[0]->message);
        $this->assertSame('Cart', $r->issues[0]->component);
    }

    public function test_builtin_without_at_is_flagged(): void
    {
        $r = $this->linter->lint('root = Card("x", Count([1]))');
        $this->assertStringContainsString('@Count', $r->issues[0]->message);
    }

    public function test_builtin_with_at_is_fine(): void
    {
        $this->assertSame([], $this->codes('root = Card("n", "d", "x" + @Count([1,2]))'));
    }

    public function test_unknown_at_function_is_warning(): void
    {
        $r = $this->linter->lint('root = Card(@Mystery(1))');
        $this->assertTrue($r->passes());
        $this->assertTrue($r->has('unknown-function'));

        $custom = new OutputLinter((new ComponentRegistry)->register('Card', ['title' => 'string']), ['Mystery']);
        $this->assertFalse($custom->lint('root = Card(@Mystery(1))')->has('unknown-function'));
    }

    public function test_missing_required_prop(): void
    {
        $r = $this->linter->lint('root = Card()');
        $this->assertSame(['missing-required'], $this->codes('root = Card()'));
        $this->assertStringContainsString('"title"', $r->issues[0]->message);
    }

    public function test_null_for_required_prop_is_missing(): void
    {
        $this->assertSame(['missing-required'], $this->codes('root = Card(null, "d")'));
    }

    public function test_null_skips_optional_prop(): void
    {
        $this->assertSame([], $this->codes('root = Card("t", null, "badge")'));
    }

    public function test_too_many_args(): void
    {
        $this->assertSame(['too-many-args'], $this->codes('root = Card("a", "b", "c", "d")'));
    }

    public function test_invalid_enum_value(): void
    {
        $r = $this->linter->lint('root = Alert("danger", "Oops")');
        $this->assertSame(['invalid-enum'], $this->codes('root = Alert("danger", "Oops")'));
        $this->assertStringContainsString('info, success, warning, error', $r->issues[0]->message);
    }

    public function test_valid_enum_and_optional_enum(): void
    {
        $this->assertSame([], $this->codes('root = Alert("warning", "Hi")'));
        $this->assertSame([], $this->codes('root = Stat("L", "1", "up")'));
        $this->assertSame(['invalid-enum'], $this->codes('root = Stat("L", "1", "sideways")'));
    }

    public function test_enum_through_reference_is_resolved(): void
    {
        $this->assertSame(['invalid-enum'], $this->codes("t = \"nope\"\nroot = Alert(t, \"x\")"));
    }

    public function test_type_mismatches(): void
    {
        $this->assertSame(['type-mismatch'], $this->codes('root = Counter("five")'));
        $this->assertSame(['type-mismatch'], $this->codes('root = Counter(1.5)'));
        $this->assertSame(['type-mismatch'], $this->codes('root = Counter(1, "x")'));
        $this->assertSame(['type-mismatch'], $this->codes('root = Counter(1, 1.0, "yes")'));
        $this->assertSame(['type-mismatch'], $this->codes('root = Counter(1, null, null, "a")'));
        $this->assertSame(['type-mismatch'], $this->codes('root = Counter(1, null, null, null, "a")'));
        $this->assertSame(['type-mismatch'], $this->codes('root = Counter(1, null, null, [1])'));
        $this->assertSame([], $this->codes('root = Counter(1, 2.5, true, ["a"], [1, 2])'));
    }

    public function test_number_for_string_prop_is_only_a_warning(): void
    {
        $r = $this->linter->lint('root = Stat("L", 42)');
        $this->assertTrue($r->passes());
        $this->assertTrue($r->has('type-mismatch'));
        $this->assertFalse($r->passes(strict: true));
    }

    public function test_wrong_component_in_typed_array(): void
    {
        $r = $this->linter->lint('root = Stack([Alert("info", "x")])');
        $this->assertSame(['wrong-component'], $this->codes('root = Stack([Alert("info", "x")])'));
        $this->assertStringContainsString('expects Card', $r->issues[0]->message);
    }

    public function test_wrong_component_via_reference(): void
    {
        $this->assertSame(['wrong-component'], $this->codes("a = Alert(\"info\", \"x\")\nroot = Stack([a])"));
    }

    public function test_scalar_in_component_array(): void
    {
        $this->assertSame(['wrong-component'], $this->codes('root = Stack(["x"])'));
    }

    public function test_unresolved_reference(): void
    {
        $r = $this->linter->lint('root = Stack([missing])');
        $this->assertSame(['unresolved-reference'], $this->codes('root = Stack([missing])'));
        $this->assertTrue($r->fails());
    }

    public function test_undeclared_state_is_warning(): void
    {
        $r = $this->linter->lint('root = Card($title)');
        $this->assertTrue($r->passes());
        $this->assertTrue($r->has('undeclared-state'));
        $this->assertSame([], $this->codes("\$title = \"x\"\nroot = Card(\$title)"));
    }

    public function test_orphan_statement_warning(): void
    {
        $r = $this->linter->lint("unused = Card(\"u\")\nroot = Card(\"r\")");
        $this->assertTrue($r->passes());
        $this->assertTrue($r->has('orphan-statement'));
    }

    public function test_state_and_query_are_not_orphans(): void
    {
        $out = "\$n = 1\ndata = Query(\"/api\", {a: 1})\nroot = Card(\"r\")";
        $this->assertSame([], $this->codes($out));
    }

    public function test_query_args_keep_statements_reachable(): void
    {
        $out = "url = \"/x\"\ndata = Query(url)\nroot = Card(\"r\")";
        $this->assertSame([], $this->codes($out));
    }

    public function test_inline_query_is_flagged_in_value_position(): void
    {
        $this->assertContains('inline-reserved', $this->codes('root = Stack([Query("/x")])'));
    }

    public function test_duplicate_statement_warning(): void
    {
        $this->assertContains('duplicate-statement', $this->codes("a = Card(\"1\")\na = Card(\"2\")\nroot = Stack([a])"));
    }

    public function test_root_must_be_component(): void
    {
        $this->assertSame(['root-not-component'], $this->codes('root = "text"'));
    }

    public function test_syntax_errors_are_reported_and_recovered(): void
    {
        $r = $this->linter->lint("a = Card(\"x\"\nroot = Card(\"ok\")");
        // unclosed paren swallows the rest of the program
        $this->assertTrue($r->has('syntax-error'));

        $r = $this->linter->lint("a = + \nroot = Card(\"ok\")");
        $this->assertTrue($r->has('syntax-error'));
        $this->assertSame(1, $r->issues[0]->line);
        $this->assertFalse($r->has('missing-root'));
    }

    public function test_unterminated_string(): void
    {
        $this->assertContains('unterminated-string', $this->codes('root = Card("oops'));
    }

    public function test_multiline_statements_and_ternary(): void
    {
        $out = "\$c = 1\nlabel = \$c > 0\n  ? \"Has\"\n  : \"Empty\"\nroot = Card(\n  label,\n  \"d\"\n)";
        $this->assertSame([], $this->codes($out));
    }

    public function test_comments_and_commas_are_ignored(): void
    {
        $out = "// header\n# note\nroot = Card(\"a // not a comment\" \"d\") // trailing";
        $this->assertSame([], $this->codes($out));
    }

    public function test_single_quoted_strings_and_negative_numbers(): void
    {
        $this->assertSame([], $this->codes("root = Counter(-3, 1e3, true, ['it\\'s'])"));
        $this->assertSame([], $this->codes('root = Counter(5 - 2)'));
    }

    public function test_object_and_member_access(): void
    {
        $out = "d = Query(\"/x\")\nroot = Card(d.items[0].name, null, {a: 1, \"b\": [2]}.a ? \"x\" : \"y\")";
        $this->assertSame([], $this->codes($out));
    }

    public function test_trailing_tokens_warning(): void
    {
        $this->assertContains('trailing-tokens', $this->codes('root = Card("a") )'));
    }

    public function test_line_numbers_point_at_the_issue(): void
    {
        $r = $this->linter->lint("a = Card(\"x\")\nb = Cart(\"y\")\nroot = Stack([a])");
        $issue = collect($r->issues)->firstWhere('code', 'unknown-component');
        $this->assertSame(2, $issue->line);
        $this->assertSame('b', $issue->statement);
    }

    public function test_feedback_and_to_array(): void
    {
        $r = $this->linter->lint('root = Cart("x")');
        $this->assertStringContainsString('[unknown-component]', $r->feedback());
        $arr = $r->toArray();
        $this->assertFalse($arr['passes']);
        $this->assertSame(1, $arr['errors']);
        $this->assertSame('unknown-component', $arr['issues'][0]['code']);
    }

    // ---- fence extraction -------------------------------------------------

    public function test_fenced_program_is_extracted_with_original_line_numbers(): void
    {
        $out = "Here you go:\n```openui\nroot = Cart(\"x\")\n```\nEnjoy!";
        $r = $this->linter->lint($out);
        $this->assertSame(['unknown-component'], array_map(fn ($i) => $i->code, $r->issues));
        $this->assertSame(3, $r->issues[0]->line);
    }

    public function test_multiple_blocks_are_joined(): void
    {
        $out = "```openui\na = Card(\"1\")\n```\ntext\n```openui\nroot = Stack([a])\n```";
        $this->assertSame([], $this->codes($out));
    }

    public function test_code_after_tag_on_opening_line(): void
    {
        $this->assertSame([], $this->codes("```openui root = Card(\"x\")\n```"));
    }

    public function test_unterminated_fence_runs_to_end(): void
    {
        $this->assertSame([], $this->codes("```openui\nroot = Card(\"x\")"));
    }

    public function test_openui_js_blocks_are_skipped(): void
    {
        $out = "```openui\nroot = Card(\"x\")\n```\n```openui-js\nconst a = 1\n```";
        $this->assertSame([], $this->codes($out));
    }

    public function test_program_outside_fences_when_blocks_are_not_the_program(): void
    {
        $out = "root = Card(\"x\")\n```js\nconsole.log(1)\n```";
        $this->assertSame([], $this->codes($out));
    }

    public function test_marker_lines_are_ignored(): void
    {
        $this->assertSame([], $this->codes("]]>openui:start\nroot = Card(\"x\")\n]]>openui:end"));
    }

    public function test_inline_triple_backticks_are_not_fences(): void
    {
        $ex = (new ProgramExtractor)->extract("```x``` and\nroot = Card(\"x\")");
        $this->assertStringContainsString('root = Card', $ex);
    }
}
