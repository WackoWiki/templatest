<?php

declare(strict_types=1);

namespace Templatest\Tests;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Templatest\TemplatestFilters;

#[CoversClass(TemplatestFilters::class)]
final class TemplatestFiltersTest extends TestCase
{
	private TemplatestFilters $filters;

	protected function setUp(): void
	{
		$this->filters = new TemplatestFilters();
	}

	private function set_loc(string $loc): void
	{
		$reflection = new \ReflectionClass($this->filters);
		$prop = $reflection->getProperty('loc');
		$prop->setAccessible(true);
		$prop->setValue($this->filters, $loc);
	}

	public function test_constructor_registers_all_built_in_filters(): void
	{
		$registered = $this->filters->get_filters();

		foreach (['escape', 'e', 'default', 'format', 'stringify', 'date', 'join',
				  'lower', 'upper', 'number', 'void', 'index', 'replace',
				  'json_encode', 'json_decode', 'sp2nbsp', 'spaceless',
				  'regex', 'trim', 'url_encode', 'striptags', 'nl2br',
				  'truncate', 'split', 'list', 'enclose', 'check', 'checkbox',
				  'select', 'pre'] as $name)
		{
			$this->assertArrayHasKey($name, $registered, "filter '$name' must be registered");
		}
	}

	public function test_escape_filter(): void
	{
		$this->assertSame('&lt;b&gt;', $this->filters->call_filter('escape', '<b>', ['html']));
	}

	public function test_escape_filter_also_accessible_as_e(): void
	{
		$this->assertSame('&lt;b&gt;', $this->filters->call_filter('e', '<b>', ['html']));
	}

	public function test_escape_filter_raw_passes_through(): void
	{
		$this->assertSame('<b>', $this->filters->call_filter('escape', '<b>', ['raw']));
	}

	public function test_escape_filter_invalid_mode_triggers_warning(): void
	{
		$this->set_loc('test:1');

		$this->expectException(\PHPUnit\Framework\Error\Warning::class);
		$this->filters->call_filter('escape', 'x', ['no_such_mode']);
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
		$this->assertSame('',	  $this->filters->call_filter('default', '', ['fallback']));
	}

	public function test_format_filter(): void
	{
		$this->assertSame('3.14', $this->filters->call_filter('format', 3.14159, ['%.2f']));
	}

	public function test_stringify_filter(): void
	{
		$this->assertSame('[1, 2]', $this->filters->call_filter('stringify', [1, 2]));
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
		$this->assertSame('abc', $this->filters->call_filter('join', ['a', 'b', 'c'], [' ]));
	}

	public function test_lower_filter(): void
	{
		$this->assertSame('hello', $this->filters->call_filter('lower', 'HELLO'));
	}

	public function test_upper_filter(): void
	{
		$this->assertSame('HELLO', $this->filters->call_filter('upper', 'hello'));
	}

	public function test_number_filter_defaults(): void
	{
		$this->assertSame('1.234', $this->filters->call_filter('number', 1234));
	}

	public function test_number_filter_custom_decimals(): void
	{
		$this->assertSame('1.234,57', $this->filters->call_filter('number', 1234.567, [2, ',', '.']));
	}

	public function test_void_filter_returns_null(): void
	{
		$this->assertNull($this->filters->call_filter('void', 'whatever'));
	}

	public function test_index_filter_with_dotted_path(): void
	{
		$data = ['user' => ['name' => 'Alice', 'age' => 30]];
		$this->assertSame('Alice', $this->filters->call_filter('index', $data, ['user.name']));
		$this->assertSame(30,	 $this->filters->call_filter('index', $data, ['user.age']));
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
		$this->assertSame('[1,2,3]', $this->filters->call_filter('json_encode', [1, 2, 3]));
	}

	public function test_json_encode_filter_with_option_short_name(): void
	{
		$result = $this->filters->call_filter('json_encode', ['a' => 1], ['pretty']);
		$this->assertStringContainsString("\n", $result);
	}

	public function test_json_encode_filter_with_full_constant_name(): void
	{
		$result = $this->filters->call_filter('json_encode', ['a' => 1], ['JSON_PRETTY_PRINT']);
		$this->assertStringContainsString("\n", $result);
	}

	public function test_json_decode_filter(): void
	{
		$this->assertSame(['a' => 1], $this->filters->call_filter('json_decode', '{"a":1}'));
	}

	public function test_sp2nbsp_filter(): void
	{
		$this->assertSame('a&nbsp;&nbsp;', $this->filters->call_filter('sp2nbsp', 'a  '));
	}

	public function test_spaceless_filter_strips_spaces_between_tags(): void
	{
		$input = '<div>  <span>hi</span>  </div>';
		$result = $this->filters->call_filter('spaceless', $input);
		$this->assertStringNotContainsString('> <', $result);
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

		$this->expectException(\PHPUnit\Framework\Error\Warning::class);
		$this->filters->call_filter('regex', 'hello', ['/[invalid/', 'x']);
	}

	public function test_trim_filter(): void
	{
		$this->assertSame('hello', $this->filters->call_filter('trim', "  hello  \n"));
	}

	public function test_url_encode_filter_scalar(): void
	{
		$this->assertSame('hello%20world', $this->filters->call_filter('url_encode', 'hello world'));
	}

	public function test_url_encode_filter_array(): void
	{
		$result = $this->filters->call_filter('url_encode', ['a' => 1, 'b' => 2]);
		$this->assertSame('a=1&b=2', $result);
	}

	public function test_striptags_filter(): void
	{
		$this->assertSame('hello', $this->filters->call_filter('striptags', '<b>hello</b>'));
	}

	public function test_striptags_filter_with_allowable(): void
	{
		$this->assertSame('<b>hi</b>',
			$this->filters->call_filter('striptags', '<b>hi</b><i>x</i>', ['<b>'])
		);
	}

	public function test_nl2br_filter_wraps_in_paragraphs(): void
	{
		$result = $this->filters->call_filter('nl2br', "a\n\nb");
		$this->assertStringContainsString('<p>',  $result);
		$this->assertStringContainsString('</p>', $result);
	}

	public function test_truncate_filter_short_value_untouched(): void
	{
		$this->assertSame('hi', $this->filters->call_filter('truncate', 'hi', [10]));
	}

	public function test_truncate_filter_long_value_truncated(): void
	{
		$result = $this->filters->call_filter('truncate', 'hello world foo bar', [10]);
		$this->assertStringContainsString('...', $result);
		$this->assertLessThanOrEqual(20, mb_strlen($result));
	}

	public function test_split_filter_with_delimiter(): void
	{
		$this->assertSame(['a', 'b', 'c'], $this->filters->call_filter('split', 'a,b,c', [',']));
	}

	public function test_split_filter_with_empty_delimiter(): void
	{
		$this->assertSame(['a', 'b'], $this->filters->call_filter('split', 'ab', [' , 1]));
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
		$this->assertStringContainsString('checked', $this->filters->call_filter('check', '1', [1]));
	}

	public function test_check_filter_not_checked(): void
	{
		$this->assertStringNotContainsString('checked', $this->filters->call_filter('check', '0', [1]));
	}

	public function test_checkbox_filter(): void
	{
		$this->assertStringContainsString('checked',	$this->filters->call_filter('checkbox', '1'));
		$this->assertStringNotContainsString('checked',  $this->filters->call_filter('checkbox', '0'));
	}

	public function test_select_filter(): void
	{
		$this->assertStringContainsString('selected',	$this->filters->call_filter('select', 'a', ['a']));
		$this->assertStringNotContainsString('selected',  $this->filters->call_filter('select', 'b', ['a']));
	}

	public function test_pre_filter_sets_pre_flag(): void
	{
		$this->filters->call_filter('pre', 'anything');
		$reflection = new \ReflectionClass($this->filters);
		$prop = $reflection->getProperty('pre');
		$prop->setAccessible(true);
		$this->assertTrue($prop->getValue($this->filters));
	}

	public function test_custom_filter_registration(): void
	{
		$this->filters->filter('myfilter', fn($v) => strtoupper($v));
		$this->assertSame('HELLO', $this->filters->call_filter('myfilter', 'hello'));
	}

	public function test_get_filters_excludes_class_methods(): void
	{
		$list = $this->filters->get_filters();
		foreach ($list as $func)
		{
			if (is_array($func))
			{
				$this->assertNotSame($this->filters, $func[0],
					'get_filters must not return class-method entries');
			}
		}
	}

	public function test_set_filters_replaces_list(): void
	{
		$this->filters->set_filters([
			'a' => fn($v) => $v . '!',
			'b' => fn($v) => $v . '?',
		]);
		$this->assertSame('hi!', $this->filters->call_filter('a', 'hi'));
		$this->assertSame('hi?', $this->filters->call_filter('b', 'hi'));
	}

	public function test_unknown_filter_triggers_warning(): void
	{
		$this->set_loc('test:1');

		$this->expectException(\PHPUnit\Framework\Error\Warning::class);
		$this->filters->call_filter('no_such_filter_xyz', 'value');
	}
}
