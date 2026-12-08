<?php

declare(strict_types=1);

namespace Templatest\Tests;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Templatest\Templatest;
use Templatest\TemplatestUser;

#[CoversClass(TemplatestUser::class)]
final class TemplatestUserTest extends TestCase
{
	use CapturesWarnings;

	private string $template_dir;

	protected function setUp(): void
	{
		Templatest::reset_state();
		clearstatcache();
		$this->template_dir = __DIR__ . '/Templates';
		if (!is_dir($this->template_dir))
		{
			mkdir($this->template_dir, 0777, true);
		}
	}

	protected function tearDown(): void
	{
		Templatest::reset_state();
	}

	private function make_template(string $content): TemplatestUser
	{
		$path = $this->template_dir . '/user_' . uniqid() . '.tpl';
		file_put_contents($path, $content);

		return Templatest::read($path);
	}

	/**
	 * Read a magic property of a template.
	 *
	 * The property is read through a variable name so that static analysis
	 * cannot narrow its type down to the value which was written before.
	 */
	private function magic_get(TemplatestUser $tpl, string $name): mixed
	{
		return $tpl->$name;
	}

	// ------------------------------------------------------------------
	// Rendering
	// ------------------------------------------------------------------

	public function test_string_conversion_renders_template(): void
	{
		$tpl = $this->make_template(
			"[ === main === ]\nhello\n");

		$this->assertSame('hello', (string) $tpl);
	}

	public function test_rendering_is_idempotent(): void
	{
		$tpl = $this->make_template(
			"[ === main === ]\n[= row _ =\n\t<r>[ ' a ' ]-[ ' b ' ]</r>\n=]\n");

		$tpl->row_a = 'A';
		$tpl->row_b = 'B';

		$first  = (string) $tpl;
		$second = (string) $tpl;

		$this->assertSame($first, $second);
	}

	public function test_main_pattern_is_instantiated_on_first_set(): void
	{
		// Without any value being set the main pattern is not instantiated
		// and therefore nothing is rendered.
		$tpl = $this->make_template(
			"[ === main === ]\nA[ ' x ' ]B\n");

		$this->assertSame('', (string) $tpl);

		$tpl->x = 'X';

		$this->assertSame("AXB\n", (string) $tpl);
	}

	// ------------------------------------------------------------------
	// set()
	// ------------------------------------------------------------------

	public function test_set_with_positional_arguments(): void
	{
		$tpl = $this->make_template(
			"[ === main === ]\nhead\n[= item _ =\n\t<li>[ ' text ' ]</li>\n=]\ntail\n");

		$tpl->set('item', 'text', 'V');

		$this->assertSame("head\n<li>V</li>\ntail\n", (string) $tpl);
	}

	public function test_set_with_underscore_path(): void
	{
		$tpl = $this->make_template(
			"[ === main === ]\nhead\n[= item _ =\n\t<li>[ ' text ' ]</li>\n=]\ntail\n");

		$tpl->set('item_text', 'V');

		$this->assertSame("head\n<li>V</li>\ntail\n", (string) $tpl);
	}

	public function test_set_with_array_path(): void
	{
		$tpl = $this->make_template(
			"[ === main === ]\nhead\n[= item _ =\n\t<li>[ ' text ' ]</li>\n=]\ntail\n");

		$tpl->set(['item', 'text'], 'V');

		$this->assertSame("head\n<li>V</li>\ntail\n", (string) $tpl);
	}

	public function test_set_with_nested_map(): void
	{
		$tpl = $this->make_template(
			"[ === main === ]\nhead\n[= item _ =\n\t<li>[ ' text ' ]</li>\n=]\ntail\n");

		$tpl->set('item', ['text' => 'V']);

		$this->assertSame("head\n<li>V</li>\ntail\n", (string) $tpl);
	}

	public function test_set_with_map_only_is_not_supported(): void
	{
		// A map is only understood as the value of a path, not as a path
		// on its own.
		$tpl = $this->make_template(
			"[ === main === ]\nhead\n[= item _ =\n\t<li>[ ' text ' ]</li>\n=]\ntail\n");

		$this->ignore_warnings(function () use ($tpl): void {
			$tpl->set(['item_text' => 'V']);
		});

		$this->assertSame('', (string) $tpl);
	}

	public function test_set_with_true_instantiates_only(): void
	{
		$tpl = $this->make_template(
			"[ === main === ]\nhead\n[= item _ =\n\t<li>[ ' text ' ]</li>\n=]\ntail\n");

		$tpl->set('item', true);

		$this->assertSame("head\n<li></li>\ntail\n", (string) $tpl);
	}

	public function test_set_with_false_or_null_is_skipped(): void
	{
		$tpl = $this->make_template(
			"[ === main === ]\nhead\n[= item _ =\n\t<li>[ ' text ' ]</li>\n=]\ntail\n");

		$tpl->set('item_text', false);
		$tpl->set('item_text', null);

		$this->assertSame('', (string) $tpl);
	}

	public function test_set_without_arguments_returns_early(): void
	{
		$tpl = $this->make_template(
			"[ === main === ]\nA[ ' x ' ]B\n");

		$tpl->set();

		$this->assertSame('', (string) $tpl);
	}

	public function test_set_reports_undeclared_variable(): void
	{
		$tpl = $this->make_template(
			"[ === main === ]\nA[ ' x ' ]B\n");

		$this->assert_warning_contains(
			'variable undeclared',
			function () use ($tpl): void {
				$tpl->no_such_var = 'value';
			}
		);
	}

	public function test_set_reports_undeclared_variable_of_a_subpattern(): void
	{
		$tpl = $this->make_template(
			"[ === main === ]\n[= item _ =\n\t<li>[ ' text ' ]</li>\n=]\n");

		$this->assert_warning_contains(
			'variable undeclared',
			function () use ($tpl): void {
				$tpl->item_nosuchvar = 'value';
			}
		);
	}

	public function test_set_on_a_static_pattern_reports_error(): void
	{
		$path = $this->template_dir . '/static_only_' . uniqid() . '.tpl';
		file_put_contents($path, "[ === main === ]\nfully static\n");

		$tpl = Templatest::read($path);

		$this->assert_warning_contains(
			'nothing to set',
			function () use ($tpl): void {
				$tpl->set('x', 'y');
			}
		);
	}

	public function test_repeated_setting_commits_and_reinstantiates(): void
	{
		$tpl = $this->make_template(
			"[ === main === ]\n[= item _ =\n\t<li>[ ' text ' ]</li>\n=]\n");

		$tpl->item_text = 'first';
		$tpl->item_text = 'second';

		$result = (string) $tpl;
		$this->assertStringContainsString('first', $result);
		$this->assertStringContainsString('second', $result);
	}

	// ------------------------------------------------------------------
	// Magic accessors
	// ------------------------------------------------------------------

	public function test_magic_set_writes_a_variable(): void
	{
		$tpl = $this->make_template(
			"[ === main === ]\nA[ ' x ' ]B\n");

		$tpl->x = 'X';

		$this->assertSame("AXB\n", (string) $tpl);
	}

	public function test_magic_get_returns_the_number_of_instantiations(): void
	{
		$tpl = $this->make_template(
			"[ === main === ]\n[= item _ =\n\t<li>[ ' text ' ]</li>\n=]\n");

		$tpl->item_text = 'one';
		$tpl->item_text = 'two';

		$count = $this->magic_get($tpl, 'item');
		$this->assertIsInt($count);
		$this->assertSame(2, $count);
	}

	public function test_magic_get_returns_zero_for_unknown_paths(): void
	{
		$tpl = $this->make_template(
			"[ === main === ]\n[= item _ =\n\t<li>[ ' text ' ]</li>\n=]\n");

		$tpl->item_text = 'one';

		$count = $this->magic_get($tpl, 'nosuch');
		$this->assertIsInt($count);
		$this->assertSame(0, $count);
	}

	public function test_magic_get_does_not_count_variables(): void
	{
		$tpl = $this->make_template(
			"[ === main === ]\nA[ ' x ' ]B\n");

		$tpl->x = 'one';
		$tpl->x = 'two';
		$tpl->x = 'three';

		$count = $this->magic_get($tpl, 'x');
		$this->assertIsInt($count);
		$this->assertSame(0, $count);
	}

	public function test_enter_and_leave_manage_the_name_prefix(): void
	{
		$tpl = $this->make_template(
			"[ === main === ]\n[= user _ =\n\t[ ' name ' ]\n=]\n");

		$depth = $tpl->enter('user_');
		$this->assertSame(0, $depth);

		$tpl->name = 'Alice';

		$tpl->leave();

		$this->assertSame("Alice\n", (string) $tpl);
	}

	public function test_enter_returns_the_previous_depth(): void
	{
		$tpl = $this->make_template(
			"[ === main === ]\n[= user _ =\n\t[ ' name ' ]\n=]\n");

		$this->assertSame(0, $tpl->enter('user_'));
		$this->assertSame(1, $tpl->enter('user_'));

		$tpl->leave();
		$tpl->leave();
	}

	// ------------------------------------------------------------------
	// Clone and invocation
	// ------------------------------------------------------------------

	public function test_clone_by_magic_call(): void
	{
		$tpl = $this->make_template(
			"[ === main === ]\nMAIN[ ' x ' ]\n" .
			"[ === other === ]\nOTHER[ ' x ' ]\n");

		$clone = $tpl->other();
		$this->assertInstanceOf(TemplatestUser::class, $clone);

		$clone->x = 'clone_value';

		$clone_result = (string) $clone;
		$this->assertStringContainsString('OTHERclone_value', $clone_result);
		$this->assertStringNotContainsString('clone_value', (string) $tpl);
	}

	public function test_invoke_calls_set_with_args(): void
	{
		if (defined('TEMPLATEST_UPSTREAM'))
		{
			$this->markTestSkipped('the original implementation of __invoke() is broken');
		}

		// The original implementation of __invoke() was broken, it called
		// __set() with a single argument and always raised an
		// ArgumentCountError.
		$tpl = $this->make_template(
			"[ === main === ]\n[= item _ =\n\t<li>[ ' text ' ]</li>\n=]\n");

		$tpl('item', 'text', 'V');

		$this->assertSame("<li>V</li>\n", (string) $tpl);
	}
}
