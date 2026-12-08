<?php

declare(strict_types=1);

namespace Templatest\Tests;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Templatest\Templatest;
use Templatest\TemplatestSetter;

/**
 * @phpstan-import-type Store from Templatest
 * @phpstan-import-type VarSet from Templatest
 */
#[CoversClass(TemplatestSetter::class)]
final class TemplatestSetterTest extends TestCase
{
	use CapturesWarnings;

	private TemplatestSetter $setter;

	/** @var Store */
	private array $store;

	protected function setUp(): void
	{
		if (defined('TEMPLATEST_UPSTREAM'))
		{
			$this->markTestSkipped('the setter test covers the internal store layout of the rewrite');
		}

		Templatest::reset_state();
		clearstatcache();

		$this->store = [
			'main'     => 'main',
			'file'     => 'fake.tpl',
			'files'    => [['fake.tpl', 7]],
			'version'  => 8,
			'setup'    => [],
			'patterns' => [
				'main' => [
					'file'   => 0,
					'line'   => 1,
					'chunks' => [],
					'escape' => 'raw',
				],
			],
		];

		$this->setter = new TemplatestSetter($this->store);
	}

	protected function tearDown(): void
	{
		Templatest::reset_state();
	}

	/**
	 * Build a tag entry as it is stored inside a compiled pattern.
	 *
	 * @param list<list<string>> $pipe
	 *
	 * @return VarSet
	 */
	private function tag(int $place = 0, string|false $block = false, array $pipe = []): array
	{
		return [
			'place' => $place,
			'line'  => 1,
			'block' => $block,
			'pipe'  => $pipe,
		];
	}

	public function test_assign_writes_chunk(): void
	{
		$tpl = &$this->store['patterns']['main'];

		$this->setter->assign($tpl, $this->tag(), 'hello');

		$this->assertSame('hello', $tpl['chunks'][0]);
		$this->assertArrayHasKey('sets', $tpl);
		$this->assertSame(1, ($tpl['sets'] ?? [])[0]);
	}

	public function test_assign_skips_null_and_false(): void
	{
		$tpl = &$this->store['patterns']['main'];

		$this->setter->assign($tpl, $this->tag(), null);
		$this->setter->assign($tpl, $this->tag(), false);

		$this->assertSame([], $tpl['chunks']);
	}

	public function test_assign_skips_null_before_the_filter_pipe_runs(): void
	{
		$tpl = &$this->store['patterns']['main'];

		$this->setter->assign($tpl, $this->tag(pipe: [['default', 'X']]), null);

		$this->assertSame([], $tpl['chunks']);
	}

	public function test_assign_applies_filter_pipe(): void
	{
		$tpl = &$this->store['patterns']['main'];

		$this->setter->assign($tpl, $this->tag(pipe: [['upper']]), 'hello');

		$this->assertSame('HELLO', $tpl['chunks'][0]);
	}

	public function test_assign_applies_multiple_filters_in_pipe(): void
	{
		$tpl = &$this->store['patterns']['main'];

		$this->setter->assign($tpl, $this->tag(pipe: [['trim'], ['upper']]), '  hi  ');

		$this->assertSame('HI', $tpl['chunks'][0]);
	}

	public function test_default_filter_does_not_substitute_an_empty_string(): void
	{
		$tpl = &$this->store['patterns']['main'];

		$this->setter->assign($tpl, $this->tag(pipe: [['default', 'X']]), '');

		$this->assertSame('', $tpl['chunks'][0]);
	}

	public function test_assign_skips_rest_of_pipe_when_filter_returns_null(): void
	{
		$tpl = &$this->store['patterns']['main'];

		$this->setter->assign($tpl, $this->tag(pipe: [['void'], ['upper']]), 'x');

		$this->assertSame([], $tpl['chunks']);
	}

	public function test_assign_applies_default_escaping_when_last_filter_not_escape(): void
	{
		$tpl = &$this->store['patterns']['main'];
		$tpl['escape'] = 'html';

		$this->setter->assign($tpl, $this->tag(pipe: [['upper']]), 'a&b');

		$this->assertSame('A&' . 'amp;B', $tpl['chunks'][0]);
	}

	public function test_assign_does_not_escape_when_last_filter_is_escape(): void
	{
		$tpl = &$this->store['patterns']['main'];
		$tpl['escape'] = 'html';

		$this->setter->assign($tpl, $this->tag(pipe: [['escape', 'raw']]), 'a&b');

		$this->assertSame('a&b', $tpl['chunks'][0]);
	}

	public function test_index_filter_sugar_uses_the_dotted_path(): void
	{
		$tpl = &$this->store['patterns']['main'];

		$this->setter->assign($tpl, $this->tag(pipe: [['a.b']]), ['a' => ['b' => 1]]);

		$this->assertSame('1', $tpl['chunks'][0]);
	}

	public function test_index_filter_sugar_with_leading_dot(): void
	{
		$tpl = &$this->store['patterns']['main'];

		$this->setter->assign($tpl, $this->tag(pipe: [['.b']]), ['b' => 1]);

		$this->assertSame('1', $tpl['chunks'][0]);
	}

	public function test_assign_strips_control_chars(): void
	{
		$tpl = &$this->store['patterns']['main'];

		$this->setter->assign($tpl, $this->tag(), "hi\x00there");

		$this->assertSame('hithere', $tpl['chunks'][0]);
	}

	public function test_assign_converts_non_stringifiable_to_string(): void
	{
		$tpl = &$this->store['patterns']['main'];

		$this->assert_warning_contains(
			'value expected to be string',
			function () use (&$tpl): void {
				$this->setter->assign($tpl, $this->tag(), [1, 2, 3]);
			}
		);

		$this->assertSame('[1, 2, 3]', $tpl['chunks'][0]);
	}

	public function test_assign_appends_when_prefix0_and_sets_are_present(): void
	{
		$tpl = &$this->store['patterns']['main'];
		$tpl['chunks'][0] = 'first';
		$tpl['sets'] = [0 => 1];

		$this->setter->assign($tpl, $this->tag(), 'second', 4);

		$this->assertSame('firstsecond', $tpl['chunks'][0]);
	}

	public function test_assign_block_auto_indents(): void
	{
		$tpl = &$this->store['patterns']['main'];

		$this->setter->assign($tpl, $this->tag(block: '    '), "line1\nline2");

		$result = (string) $tpl['chunks'][0];
		$this->assertStringContainsString("\n", $result);

		foreach (explode("\n", $result) as $line)
		{
			if ($line !== '')
			{
				$this->assertStringStartsWith('    ', $line);
			}
		}
	}

	public function test_assign_inline_strips_newlines(): void
	{
		$tpl = &$this->store['patterns']['main'];

		$this->setter->assign($tpl, $this->tag(), "hello\nworld");

		$this->assertSame('hello world', $tpl['chunks'][0]);
	}

	public function test_assign_inline_collapses_whitespace(): void
	{
		$tpl = &$this->store['patterns']['main'];

		$this->setter->assign($tpl, $this->tag(), "a\n\n\nb");

		$this->assertSame('a b', $tpl['chunks'][0]);
	}

	public function test_assign_pre_flag_skips_auto_indent(): void
	{
		$this->setter->call_filter('pre', 'x');

		$tpl = &$this->store['patterns']['main'];

		$this->setter->assign($tpl, $this->tag(block: '    '), "line1\nline2");

		$result = (string) $tpl['chunks'][0];
		$this->assertStringContainsString('line1', $result);
		$this->assertStringContainsString('line2', $result);
	}

	public function test_assign_static_flag_does_not_mark_as_set(): void
	{
		$tpl = &$this->store['patterns']['main'];

		$this->setter->assign($tpl, $this->tag(), 'val', null, true);

		$this->assertSame('val', $tpl['chunks'][0]);
		$this->assertArrayNotHasKey('sets', $tpl);
	}

	public function test_assign_static_two_respects_existing_chunk(): void
	{
		$tpl = &$this->store['patterns']['main'];
		$tpl['chunks'][0] = 'preset';

		$this->setter->assign($tpl, $this->tag(), 'newval', null, 2);

		$this->assertSame('preset', $tpl['chunks'][0]);
	}

	public function test_assign_static_two_writes_when_chunk_empty(): void
	{
		$tpl = &$this->store['patterns']['main'];

		$this->setter->assign($tpl, $this->tag(), 'newval', null, 2);

		$this->assertSame('newval', $tpl['chunks'][0]);
	}

	public function test_render_returns_processed_value_without_writing(): void
	{
		$tpl = $this->store['patterns']['main'];

		$result = $this->setter->render($tpl, $this->tag(pipe: [['upper']]), 'hello');

		$this->assertSame('HELLO', $result);
		$this->assertSame([], $tpl['chunks']);
	}

	public function test_patch_unknown_pattern_triggers_warning(): void
	{
		$this->assert_warning_contains(
			'unknown pattern',
			function (): void {
				$this->setter->patch('no_such_pat', 'x', 'val', 'loc');
			}
		);
	}

	public function test_patch_unknown_variable_triggers_warning(): void
	{
		$pattern = &$this->store['patterns']['main'];
		$pattern['var'] = ['a' => [$this->tag()]];

		$this->assert_warning_contains(
			'unknown variable',
			function (): void {
				$this->setter->patch('main', 'no_such_var', 'val', 'loc');
			}
		);
	}

	public function test_patch_assigns_value_to_variable(): void
	{
		$pattern = &$this->store['patterns']['main'];
		$pattern['var'] = ['a' => [$this->tag()]];

		$this->setter->patch('main', 'a', 'patched', 'loc');

		$this->assertSame('patched', $pattern['chunks'][0]);
	}

	public function test_report_error_triggers_warning(): void
	{
		$reflection = new \ReflectionClass($this->setter);
		$method = $reflection->getMethod('report_error');

		$this->assert_warning_contains(
			'oops!',
			function () use ($method): void {
				$method->invoke($this->setter, 'oops', '!');
			}
		);
	}
}
