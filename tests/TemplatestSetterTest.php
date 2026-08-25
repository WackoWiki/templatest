<?php

declare(strict_types=1);

namespace Templatest\Tests;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Templatest\Templatest;
use Templatest\TemplatestSetter;

#[CoversClass(TemplatestSetter::class)]
final class TemplatestSetterTest extends TestCase
{
	private TemplatestSetter $setter;

	/** @var array<string, mixed> */
	private array $store;

	protected function setUp(): void
	{
		Templatest::reset_state();
		clearstatcache();

		$this->store = [
			0      => 'main',
			1      => 'fake.tpl',
			2      => [[0, 'fake.tpl']],
			3      => 7,
			'main' => [
				'chunks' => [],
				'file'   => 0,
				'escape' => 'raw',
			],
		];
		$this->setter = new TemplatestSetter($this->store);
	}

	protected function tearDown(): void
	{
		Templatest::reset_state();
	}

	public function test_escaper_constant_is_raw(): void
	{
		$this->assertSame('raw', TemplatestSetter::ESCAPER);
	}

	public function test_assign_writes_chunk(): void
	{
		$tpl = &$this->store['main'];
		$sub = [0, 1, false, []];

		$this->setter->assign($tpl, $sub, 'hello');

		$this->assertSame('hello', $tpl['chunks'][0]);
		$this->assertArrayHasKey('sets', $tpl);
		$this->assertSame(1, $tpl['sets'][0]);
	}

	public function test_assign_skips_null_and_false(): void
	{
		$tpl = &$this->store['main'];
		$sub = [0, 1, false, []];

		$this->setter->assign($tpl, $sub, null);
		$this->setter->assign($tpl, $sub, false);

		$this->assertArrayNotHasKey('chunks', $tpl);
	}

	public function test_assign_applies_filter_pipe(): void
	{
		$tpl = &$this->store['main'];
		$sub = [0, 1, false, [['upper']]];

		$this->setter->assign($tpl, $sub, 'hello');

		$this->assertSame('HELLO', $tpl['chunks'][0]);
	}

	public function test_assign_applies_multiple_filters_in_pipe(): void
	{
		$tpl = &$this->store['main'];
		$sub = [0, 1, false, [['default', 'X'], ['upper']]];

		$this->setter->assign($tpl, $sub, null);

		$this->assertSame('X', $tpl['chunks'][0]);
	}

	public function test_assign_skips_rest_of_pipe_when_filter_returns_null(): void
	{
		$tpl = &$this->store['main'];
		$sub = [0, 1, false, [['void'], ['upper']]];

		$this->setter->assign($tpl, $sub, 'x');

		$this->assertArrayNotHasKey('chunks', $tpl);
	}

	public function test_assign_applies_default_escaping_when_last_filter_not_escape(): void
	{
		$tpl = &$this->store['main'];
		$tpl['escape'] = 'html';
		$sub = [0, 1, false, [['upper']]];

		$this->setter->assign($tpl, $sub, 'a&b');

		$this->assertSame('A&amp;B', $tpl['chunks'][0]);
	}

	public function test_assign_does_not_escape_when_last_filter_is_escape(): void
	{
		$tpl = &$this->store['main'];
		$tpl['escape'] = 'html';
		$sub = [0, 1, false, [['escape', 'raw']]];

		$this->setter->assign($tpl, $sub, 'a&b');

		$this->assertSame('a&b', $tpl['chunks'][0]);
	}

	public function test_assign_index_filter_sugar(): void
	{
		$tpl = &$this->store['main'];
		$sub = [0, 1, false, [['foo.bar']]];

		$this->setter->assign($tpl, $sub, ['bar' => 1]);

		$this->assertSame('1', $tpl['chunks'][0]);
	}

	public function test_assign_strips_control_chars(): void
	{
		$tpl = &$this->store['main'];
		$sub = [0, 1, false, []];

		$this->setter->assign($tpl, $sub, "hi\x00there");

		$this->assertSame('hithere', $tpl['chunks'][0]);
	}

	public function test_assign_converts_non_stringifiable_to_string(): void
	{
		$tpl = &$this->store['main'];
		$sub = [0, 1, false, []];

		$this->setter->assign($tpl, $sub, [1, 2, 3]);

		$this->assertSame('[1, 2, 3]', $tpl['chunks'][0]);
	}

	public function test_assign_appends_when_prefix0_and_sets_are_present(): void
	{
		$tpl = &$this->store['main'];
		$tpl['chunks'][0] = 'first';
		$tpl['sets'][0] = 1;

		$sub = [0, 1, false, []];
		$this->setter->assign($tpl, $sub, 'second', 'prefix');

		$this->assertSame('firstsecond', $tpl['chunks'][0]);
	}

	public function test_assign_block_auto_indents(): void
	{
		$tpl = &$this->store['main'];
		$sub = [0, 1, '    ', []];
		$this->setter->assign($tpl, $sub, "line1\nline2");

		$result = $tpl['chunks'][0];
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
		$tpl = &$this->store['main'];
		$sub = [0, 1, false, []];
		$this->setter->assign($tpl, $sub, "hello\nworld");

		$this->assertSame('hello world', $tpl['chunks'][0]);
	}

	public function test_assign_inline_collapses_whitespace(): void
	{
		$tpl = &$this->store['main'];
		$sub = [0, 1, false, []];
		$this->setter->assign($tpl, $sub, "a\n\n\nb");

		$this->assertSame('a b', $tpl['chunks'][0]);
	}

	public function test_assign_pre_flag_skips_auto_indent(): void
	{
		$this->setter->filter('pre', '');
		$tpl = &$this->store['main'];
		$sub = [0, 1, '    ', []];
		$this->setter->assign($tpl, $sub, "line1\nline2");

		$result = $tpl['chunks'][0];
		$this->assertStringContainsString('line1', $result);
		$this->assertStringContainsString('line2', $result);
	}

	public function test_assign_static_flag_does_not_mark_as_set(): void
	{
		$tpl = &$this->store['main'];
		$sub = [0, 1, false, []];
		$this->setter->assign($tpl, $sub, 'val', null, true);

		$this->assertSame('val', $tpl['chunks'][0]);
		$this->assertArrayNotHasKey('sets', $tpl);
	}

	public function test_assign_static_two_respects_existing_chunk(): void
	{
		$tpl = &$this->store['main'];
		$tpl['chunks'][0] = 'preset';
		$sub = [0, 1, false, []];

		$this->setter->assign($tpl, $sub, 'newval', null, 2);
		$this->assertSame('preset', $tpl['chunks'][0]);
	}

	public function test_assign_static_two_writes_when_chunk_empty(): void
	{
		$tpl = &$this->store['main'];
		$sub = [0, 1, false, []];

		$this->setter->assign($tpl, $sub, 'newval', null, 2);
		$this->assertSame('newval', $tpl['chunks'][0]);
	}

	public function test_patch_unknown_pattern_triggers_warning(): void
	{
		$this->expectException(\PHPUnit\Framework\Error\Warning::class);
		$this->setter->patch('no_such_pat', 'x', 'val', 'loc');
	}

	public function test_patch_unknown_variable_triggers_warning(): void
	{
		$this->store['main']['var'] = ['a' => [[0, 1, false, []]]];
		$this->expectException(\PHPUnit\Framework\Error\Warning::class);
		$this->setter->patch('main', 'no_such_var', 'val', 'loc');
	}

	public function test_patch_assigns_value_to_variable(): void
	{
		$this->store['main']['var'] = ['a' => [[0, 1, false, []]]];
		$this->setter->patch('main', 'a', 'patched', 'loc');

		$this->assertSame('patched', $this->store['main']['chunks'][0]);
	}

	public function test_report_error_triggers_warning(): void
	{
		$reflection = new \ReflectionClass($this->setter);
		$method = $reflection->getMethod('report_error');
		$method->setAccessible(true);

		$this->expectException(\PHPUnit\Framework\Error\Warning::class);
		$method->invoke($this->setter, 'oops', '!');
	}
}