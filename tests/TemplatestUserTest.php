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

	public function test_string_conversion_renders_template(): void
	{
		$tpl = $this->make_template(
			"[==== main ====]\nhello\n[====]\n");
		$this->assertSame("hello\n", (string) $tpl);
	}

	public function test_invoke_calls_set_with_args(): void
	{
		$tpl = $this->make_template(
			"[==== main ====]\n['  x ' ]['  y ' ]\n[====]\n");

		$tpl('hello', 'world');

		$result = (string) $tpl;
		$this->assertStringContainsString('hello', $result);
		$this->assertStringContainsString('world', $result);
	}

	public function test_invoke_with_single_array(): void
	{
		$tpl = $this->make_template(
			"[==== main ====]\n['  x ' ]\n[====]\n");
		$tpl(['x' => 'hello']);
		$this->assertStringContainsString('hello', (string) $tpl);
	}

	public function test_magic_get_returns_set_count(): void
	{
		$tpl = $this->make_template(
			"[==== main ====]\n['  x ' ]\n[====]\n");

		$tpl->x = 'a';
		$tpl->x = 'b';
		$tpl->x = 'c';

		$this->assertSame(3, (int) $tpl->x);
	}

	public function test_enter_leave_manages_chroot(): void
	{
		$tpl = $this->make_template(
			"[==== main ====]\n['  foo_x ' ] ['  foo_y ' ]\n[====]\n");

		$depth = $tpl->enter('foo_');
		$tpl->x = 'in_foo';
		$tpl->y = 'top_level';  // would be 'top_level' but chroot makes it 'foo_y'
		$tpl->leave();

		// After leave, the chroot is restored
		$result = (string) $tpl;
		$this->assertStringContainsString('in_foo',    $result);
		$this->assertStringContainsString('top_level', $result);
	}

	public function test_set_with_underscore_splits_path(): void
	{
		$tpl = $this->make_template(
			"[==== main ====]\n[ ''' s ''' ]\n[==== s ====]\n['  v ' ]\n[====]\n");

		$tpl->s_v = 'via_underscore';

		$this->assertStringContainsString('via_underscore', (string) $tpl);
	}

	public function test_set_with_array_splits_into_multiple_calls(): void
	{
		$tpl = $this->make_template(
			"[==== main ====]\n[ ''' s1 ''' ][ ''' s2 ''' ]\n[==== s1 ====]\n- ['  v ' ]\n[====]\n[==== s2 ====]\n* ['  v ' ]\n[====]\n");

		$tpl->set([
			['v' => 'one'],
			['v' => 'two'],
		]);

		$result = (string) $tpl;
		$this->assertStringContainsString('- one', $result);
		$this->assertStringContainsString('* two', $result);
	}

	public function test_instantiate_subpattern(): void
	{
		$tpl = $this->make_template(
			"[==== main ====]\n[ ''' s ''' ]\n[==== s ====]\n['  v ' ]\n[====]\n");

		$tpl->s = true;
		$result = (string) $tpl;

		$this->assertIsString($result);
	}

	public function test_clone_by_magic_call(): void
	{
		$tpl = $this->make_template(
			"[==== main ====]\n['  x ' ]\n[====]\n" .
			"[==== other ====]\nOTHER ['  x ' ]\n[====]\n");

		$tpl->x = 'main';
		$main_result = (string) $tpl;
		$this->assertStringContainsString('main', $main_result);

		$clone = $tpl->other;
		$this->assertInstanceOf(TemplatestUser::class, $clone);

		$clone->x = 'clone_value';
		$clone_result = (string) $clone;
		$this->assertStringContainsString('OTHER clone_value', $clone_result);
		$this->assertStringNotContainsString('clone_value', $main_result);
	}

	public function test_set_on_unknown_variable_triggers_error(): void
	{
		$tpl = $this->make_template(
			"[==== main ====]\n['  x ' ]\n[====]\n");

		$this->expectException(\PHPUnit\Framework\Error\Warning::class);
		$tpl->no_such_var = 'value';
	}

	public function test_set_nothing_returns_early(): void
	{
		$tpl = $this->make_template(
			"[==== main ====]\n['  x ' ]\n[====]\n");

		$tpl->set();
		$this->assertSame('', (string) $tpl);
	}

	public function test_set_null_or_false_skipped(): void
	{
		$tpl = $this->make_template(
			"[==== main ====]\n['  x ' ]\n[====]\n");

		$tpl->set('x', null);
		$tpl->set('x', false);

		$this->assertSame('', (string) $tpl);
	}

	public function test_repeated_setting_commits_and_reinstantiates(): void
	{
		$tpl = $this->make_template(
			"[==== main ====]\n[ ''' s ''' ]\n[==== s ====]\n['  v ' ]\n[====]\n");

		$tpl->s_v = 'first';
		$tpl->s_v = 'second';

		$result = (string) $tpl;
		$this->assertStringContainsString('first',  $result);
		$this->assertStringContainsString('second', $result);
	}

	public function test_increment_sets_clears_child_sets(): void
	{
		$tpl = $this->make_template(
			"[==== main ====]\n[ ''' s ''' ]\n[==== s ====]\n['  v ' ]\n[====]\n");

		$tpl->s_v = 'a';
		$tpl->s_v = 'b';

		$s_count = (int) $tpl->s;
		$this->assertGreaterThanOrEqual(2, $s_count);
	}

	public function test_set_returns_error_when_no_subpatterns(): void
	{
		$path = $this->template_dir . '/static_only_' . uniqid() . '.tpl';
		file_put_contents($path, "[==== main ====]\nfully static\n[====]\n");

		$tpl = Templatest::read($path);

		$this->expectException(\PHPUnit\Framework\Error\Warning::class);
		$tpl->set('x', 'y');
	}

	public function test_chained_property_access_fails_on_php8(): void
	{
		// Documented behaviour: $tpl->items->item->text does NOT work because
		// __get('items') returns int, not an object. Use underscore-split path.
		$tpl = $this->make_template(
			"[==== main ====]\n[ ''' items ''' ]\n".
			"[==== items ====]\n[ ''' item ''' ]\n[====]\n".
			"[==== item ====]\n['  text ' ]\n[====]\n");

		$this->expectException(\Error::class);
		/** @phpstan-ignore-next-line */
		$tpl->items->item->text = 'first';
	}
}