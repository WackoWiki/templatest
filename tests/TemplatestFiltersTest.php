<?php

declare(strict_types=1);

namespace Templatest\Tests;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Templatest\TemplatestFilters;

#[CoversClass(TemplatestFilters::class)]
final class TemplatestFiltersTest extends TestCase
{
	use CapturesWarnings;

	private TemplatestFilters $filters;

	protected function setUp(): void
	{
		$this->filters = new TemplatestFilters();
	}

	private function set_loc(string $loc): void
	{
		$reflection = new \ReflectionClass($this->filters);

		if (!$reflection->hasProperty('loc'))
		{
			// The original engine does not declare the property, it creates
			// it on the fly.
			return;
		}

		$prop = $reflection->getProperty('loc');
		$prop->setValue($this->filters, $loc);
	}

	/**
	 * Apply a filter and return its result as a string.
	 *
	 * @param list<mixed> $args additional arguments of the filter
	 */
	private function filter_to_string(string $name, mixed $value, array $args = []): string
	{
		$result = $this->filters->call_filter($name, $value, $args);

		$this->assertIsString($result);

		return $result;
	}

	/**
	 * Convert a value into a string without using the helpers of the rewrite.
	 */
	private static function to_text(mixed $value): string
	{
		return is_scalar($value) ? (string) $value : '';
	}

	/**
	 * @return array<string, array{string, mixed, list<mixed>}>
	 */
	public static function builtin_filter_provider(): array
	{
		return [
			'escape'       => ['escape', 'value', []],
			'e'            => ['e', 'value', []],
			'default'      => ['default', 'value', ['fallback']],
			'format'       => ['format', 'value', ['%s']],
			'stringify'    => ['stringify', [1, 2], []],
			'date'         => ['date', 1705276800, ['Y']],
			'join'         => ['join', ['a', 'b'], []],
			'lower'        => ['lower', 'value', []],
			'upper'        => ['upper', 'value', []],
			'number'       => ['number', 1234, []],
			'void'         => ['void', 'value', []],
			'index'        => ['index', ['a' => 1], ['a']],
			'replace'      => ['replace', 'value', []],
			'json_encode'  => ['json_encode', [1, 2], []],
			'json_decode'  => ['json_decode', '{"a":1}', []],
			'sp2nbsp'      => ['sp2nbsp', 'value', []],
			'spaceless'    => ['spaceless', '<b>x</b>', []],
			'regex'        => ['regex', 'value', ['/a/', 'b']],
			'trim'         => ['trim', ' value ', []],
			'url_encode'   => ['url_encode', 'value', []],
			'striptags'    => ['striptags', '<b>value</b>', []],
			'nl2br'        => ['nl2br', 'value', []],
			'truncate'     => ['truncate', 'value', [10]],
			'split'        => ['split', 'value', [',']],
			'list'         => ['list', 0, ['a']],
			'enclose'      => ['enclose', 'value', []],
			'check'        => ['check', 1, [1]],
			'checkbox'     => ['checkbox', 1, []],
			'select'       => ['select', 'a', ['a']],
			'pre'          => ['pre', 'value', []],
		];
	}

	/**
	 * @param list<mixed> $args
	 */
	#[DataProvider('builtin_filter_provider')]
	public function test_builtin_filters_are_registered(string $name, mixed $value, array $args): void
	{
		// The built-in filters are not part of the user filter list, they are
		// always available.
		$this->assertArrayNotHasKey($name, $this->filters->get_filters());

		$warnings = $this->capture_warnings(function () use ($name, $value, $args): void {
			$this->filters->call_filter($name, $value, $args);
		});

		foreach ($warnings as $warning)
		{
			$this->assertStringNotContainsString('unknown filter', $warning, "filter '$name' must be known");
		}
	}

	public function test_escape_filter(): void
	{
		$expected = htmlspecialchars('<b>&"', ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'utf-8');

		$this->assertSame($expected, $this->filters->call_filter('escape', '<b>&"', ['html']));
	}

	public function test_escape_filter_also_accessible_as_e(): void
	{
		$expected = htmlspecialchars('<b>&"', ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'utf-8');

		$this->assertSame($expected, $this->filters->call_filter('e', '<b>&"', ['html']));
	}

	public function test_escape_filter_raw_passes_through(): void
	{
		$this->assertSame('<b>', $this->filters->call_filter('escape', '<b>', ['raw']));
	}

	public function test_escape_filter_for_javascript(): void
	{
		$this->assertSame('a\\x27b', $this->filters->call_filter('escape', "a'b", ['js']));
	}

	public function test_escape_filter_for_css(): void
	{
		$this->assertSame('a\\20 b', $this->filters->call_filter('escape', 'a b', ['css']));
	}

	public function test_escape_filter_for_url(): void
	{
		$this->assertSame('a%20b%26c', $this->filters->call_filter('escape', 'a b&c', ['url']));
	}

	public function test_escape_filter_for_attribute(): void
	{
		$this->assertSame('a&#x20;b&' . 'amp;c', $this->filters->call_filter('escape', 'a b&c', ['attr']));
	}

	public function test_escape_filter_invalid_mode_triggers_warning(): void
	{
		$this->set_loc('test:1');

		$this->assert_warning_contains(
			'invalid escape mode',
			function (): void {
				$this->filters->call_filter('escape', 'x', ['no_such_mode']);
			}
		);
	}

	public function test_default_filter_returns_default_for_null(): void
	{
		$this->assertSame('fallback', $this->filters->call_filter('default', null, ['fallback']));
	}

	public function test_default_filter_returns_default_for_false(): void
	{
		$this->assertSame('fallback', $this->filters->call_filter('default', false, ['fallback']));
	}

	public function test_default_filter_returns_value_when_not_empty(): void
	{
		$this->assertSame('value', $this->filters->call_filter('default', 'value', ['fallback']));
		$this->assertSame('', $this->filters->call_filter('default', '', ['fallback']));
	}

	public function test_format_filter(): void
	{
		$this->assertSame('3.14', $this->filters->call_filter('format', 3.14159, ['%.2f']));
	}

	public function test_stringify_filter(): void
	{
		$this->assertSame('[1, 2]', $this->filters->call_filter('stringify', [1, 2], []));
	}

	public function test_date_filter(): void
	{
		$this->assertSame('2024-01-15', $this->filters->call_filter('date', 1705276800, ['Y-m-d']));
	}

	public function test_join_filter(): void
	{
		$this->assertSame('a,b,c', $this->filters->call_filter('join', ['a', 'b', 'c'], [',']));
	}

	public function test_join_filter_with_empty_glue(): void
	{
		$this->assertSame('abc', $this->filters->call_filter('join', ['a', 'b', 'c'], ['']));
	}

	public function test_lower_filter(): void
	{
		$this->assertSame('hello', $this->filters->call_filter('lower', 'HELLO', []));
	}

	public function test_upper_filter(): void
	{
		$this->assertSame('HELLO', $this->filters->call_filter('upper', 'hello', []));
	}

	public function test_number_filter_defaults(): void
	{
		$this->assertSame('1.234', $this->filters->call_filter('number', 1234, []));
	}

	public function test_number_filter_custom_decimals(): void
	{
		$this->assertSame('1.234,57', $this->filters->call_filter('number', 1234.567, [2, ',', '.']));
	}

	public function test_void_filter_returns_null(): void
	{
		$this->assertNull($this->filters->call_filter('void', 'whatever', []));
	}

	public function test_index_filter_with_dotted_path(): void
	{
		$data = ['user' => ['name' => 'Alice', 'age' => 30]];
		$this->assertSame('Alice', $this->filters->call_filter('index', $data, ['user.name']));
		$this->assertSame(30, $this->filters->call_filter('index', $data, ['user.age']));
	}

	public function test_index_filter_with_leading_dot(): void
	{
		$data = ['a' => ['b' => 'c']];
		$this->assertSame('c', $this->filters->call_filter('index', $data, ['.a.b']));
	}

	public function test_index_filter_returns_null_for_missing_key(): void
	{
		$this->assertNull($this->filters->call_filter('index', ['a' => 1], ['b']));
		$this->assertNull($this->filters->call_filter('index', ['a' => 1], ['a.b']));
	}

	public function test_replace_filter(): void
	{
		$this->assertSame('foo bar',
			$this->filters->call_filter('replace', 'hello world', ['hello', 'foo', 'world', 'bar'])
		);
	}

	public function test_json_encode_filter_without_options(): void
	{
		$this->assertSame('[1,2,3]', $this->filters->call_filter('json_encode', [1, 2, 3], []));
	}

	public function test_json_encode_filter_with_full_constant_name(): void
	{
		$result = $this->filter_to_string('json_encode', ['a' => 1], ['JSON_PRETTY_PRINT']);
		$this->assertStringContainsString("\n", $result);
	}

	public function test_json_encode_filter_rejects_unknown_option(): void
	{
		$this->set_loc('test:1');

		$this->assert_warning_contains(
			'invalid json_encode option',
			function (): void {
				$this->filters->call_filter('json_encode', ['a' => 1], ['pretty']);
			}
		);
	}

	public function test_json_decode_filter(): void
	{
		$this->assertSame(['a' => 1], $this->filters->call_filter('json_decode', '{"a":1}', []));
	}

	public function test_sp2nbsp_filter(): void
	{
		$this->assertSame('a&nbsp;', $this->filters->call_filter('sp2nbsp', 'a  ', []));
		$this->assertSame('a b', $this->filters->call_filter('sp2nbsp', 'a b', []));
	}

	public function test_spaceless_filter_normalizes_whitespace(): void
	{
		$result = $this->filter_to_string('spaceless', '<div>  <span>hi</span>  </div>');
		$this->assertSame('<div> <span>hi</span> </div>', $result);
	}

	public function test_spaceless_filter_keeps_pre_content(): void
	{
		$result = $this->filter_to_string('spaceless', '<pre>  a  </pre>');
		$this->assertSame('<pre>  a  </pre>', $result);
	}

	public function test_regex_filter_replaces(): void
	{
		$this->assertSame('Xbcd', $this->filters->call_filter('regex', 'abcd', ['/a/', 'X']));
	}

	public function test_regex_filter_strict_returns_null_on_no_match(): void
	{
		$this->assertNull($this->filters->call_filter('regex', 'abcd', ['/z/', 'X', -1, true]));
	}

	public function test_regex_filter_invalid_pattern_triggers_warning(): void
	{
		$this->set_loc('test:1');

		$this->assert_warning_contains(
			'failed',
			function (): void {
				$this->filters->call_filter('regex', 'hello', ['/[invalid/', 'x']);
			}
		);
	}

	public function test_trim_filter(): void
	{
		$this->assertSame('hello', $this->filters->call_filter('trim', "  hello  \n", []));
	}

	public function test_url_encode_filter_scalar(): void
	{
		$this->assertSame('hello%20world', $this->filters->call_filter('url_encode', 'hello world', []));
	}

	public function test_url_encode_filter_array(): void
	{
		$result = $this->filters->call_filter('url_encode', ['a' => 1, 'b' => 2], []);
		$this->assertSame('a=1&b=2', $result);
	}

	public function test_striptags_filter(): void
	{
		$this->assertSame('hello', $this->filters->call_filter('striptags', '<b>hello</b>', []));
	}

	public function test_striptags_filter_with_allowable(): void
	{
		// strip_tags() keeps the text of the disallowed tags
		$this->assertSame('<b>hi</b>x',
			$this->filters->call_filter('striptags', '<b>hi</b><i>x</i>', ['<b>'])
		);
	}

	public function test_nl2br_filter_wraps_in_paragraphs(): void
	{
		$result = $this->filter_to_string('nl2br', "a\n\nb");
		$this->assertStringContainsString('<p>', $result);
		$this->assertStringContainsString('</p>', $result);
	}

	public function test_truncate_filter_short_value_untouched(): void
	{
		$this->assertSame('hi', $this->filters->call_filter('truncate', 'hi', [10]));
	}

	public function test_truncate_filter_long_value_truncated(): void
	{
		$this->assertSame('hello...', $this->filters->call_filter('truncate', 'hello world foo bar', [10]));
	}

	public function test_split_filter_with_delimiter(): void
	{
		$this->assertSame(['a', 'b', 'c'], $this->filters->call_filter('split', 'a,b,c', [',']));
	}

	public function test_split_filter_with_empty_delimiter(): void
	{
		$this->assertSame(['a', 'b'], $this->filters->call_filter('split', 'ab', ['', 1]));
	}

	public function test_list_filter_picks_element(): void
	{
		$this->assertSame('b', $this->filters->call_filter('list', 1, ['a', 'b', 'c']));
	}

	public function test_list_filter_out_of_range_returns_last(): void
	{
		$this->assertSame('c', $this->filters->call_filter('list', 99, ['a', 'b', 'c']));
	}

	public function test_enclose_filter(): void
	{
		$this->assertSame('<b>hi</b>', $this->filters->call_filter('enclose', 'hi', ['<b>', '</b>']));
	}

	public function test_check_filter_checked(): void
	{
		$this->assertSame(' value="1" checked ', $this->filters->call_filter('check', '1', [1]));
	}

	public function test_check_filter_not_checked(): void
	{
		$this->assertSame(' value="1" ', $this->filters->call_filter('check', '0', [1]));
	}

	public function test_checkbox_filter(): void
	{
		$this->assertSame(' checked ', $this->filters->call_filter('checkbox', '1', []));
		$this->assertSame('', $this->filters->call_filter('checkbox', '0', []));
	}

	public function test_select_filter(): void
	{
		$this->assertSame(' selected ', $this->filters->call_filter('select', 'a', ['a']));
		$this->assertSame('', $this->filters->call_filter('select', 'b', ['a']));
	}

	public function test_pre_filter_sets_pre_flag(): void
	{
		$this->filters->call_filter('pre', 'anything', []);

		$reflection = new \ReflectionClass($this->filters);

		if (!$reflection->hasProperty('pre'))
		{
			// The original engine does not declare the property, it creates
			// it on the fly.
			$this->markTestSkipped('the original engine does not declare the property');
		}

		$prop = $reflection->getProperty('pre');
		$this->assertTrue($prop->getValue($this->filters));
	}

	public function test_custom_filter_registration(): void
	{
		$this->filters->filter('myfilter', fn(mixed $v): string => strtoupper(self::to_text($v)));
		$this->assertSame('HELLO', $this->filters->call_filter('myfilter', 'hello', []));
	}

	public function test_get_filters_returns_user_filters_only(): void
	{
		$list = $this->filters->get_filters();

		$this->assertSame([], $list);

		$this->filters->filter('myfilter', fn(mixed $v): string => self::to_text($v));

		$list = $this->filters->get_filters();

		$this->assertCount(1, $list);
		$this->assertArrayHasKey('myfilter', $list);

		foreach ($list as $name => $func)
		{
			$this->assertIsCallable($func, "filter '$name' must be callable");
		}
	}

	public function test_get_user_filters_returns_only_user_filters(): void
	{
		if (defined('TEMPLATEST_UPSTREAM'))
		{
			$this->markTestSkipped('the original engine does not have this method');
		}

		$this->filters->filter('myfilter', fn(mixed $v): mixed => $v);

		$user = $this->filters->get_user_filters();

		$this->assertArrayHasKey('myfilter', $user);
		$this->assertArrayNotHasKey('upper', $user);
	}

	public function test_set_filters_replaces_list(): void
	{
		$this->filters->set_filters([
			'a' => fn(mixed $v): string => self::to_text($v) . '!',
			'b' => fn(mixed $v): string => self::to_text($v) . '?',
		]);
		$this->assertSame('hi!', $this->filters->call_filter('a', 'hi', []));
		$this->assertSame('hi?', $this->filters->call_filter('b', 'hi', []));
	}

	public function test_unknown_filter_triggers_warning(): void
	{
		$this->set_loc('test:1');

		$this->assert_warning_contains(
			'unknown filter',
			function (): void {
				$this->filters->call_filter('no_such_filter_xyz', 'value', []);
			}
		);
	}

	public function test_unknown_filter_returns_the_value_unchanged(): void
	{
		$this->set_loc('test:1');

		$value = null;

		$warning = $this->capture_warning(function () use (&$value): void {
			$value = $this->filters->call_filter('no_such_filter_xyz', 'value', []);
		});

		$this->assertNotNull($warning);
		$this->assertSame('value', $value);
	}
}
