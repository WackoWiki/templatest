<?php

declare(strict_types=1);

namespace Templatest\Tests;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Templatest\Helper;
use Templatest\Templatest;

#[CoversClass(Templatest::class)]
final class TemplatestTest extends TestCase
{
	use CapturesWarnings;

	private string $template_dir;

	private string $cache_dir;

	protected function setUp(): void
	{
		Templatest::reset_state();
		clearstatcache();

		$this->template_dir = __DIR__ . '/Templates';
		if (!is_dir($this->template_dir))
		{
			mkdir($this->template_dir, 0777, true);
		}
		$this->cache_dir = sys_get_temp_dir() . '/templatest_cache_' . uniqid();
		if (!is_dir($this->cache_dir))
		{
			mkdir($this->cache_dir, 0777, true);
		}
	}

	protected function tearDown(): void
	{
		Templatest::reset_state();

		if (is_dir($this->cache_dir))
		{
			foreach (glob($this->cache_dir . '/*') ?: [] as $file)
			{
				@unlink($file);
			}
			@rmdir($this->cache_dir);
		}
	}

	private function write_template(string $name, string $content): string
	{
		$path = $this->template_dir . '/' . $name;
		file_put_contents($path, $content);

		return $path;
	}

	// ------------------------------------------------------------------
	// Pattern syntax
	// ------------------------------------------------------------------

	public function test_read_static_template(): void
	{
		$path = $this->write_template('static_' . uniqid() . '.tpl',
			"[ === main === ]\njust static text\n");

		$tpl = Templatest::read($path);
		$this->assertSame('just static text', (string) $tpl);
	}

	public function test_pattern_header_accepts_any_number_of_equals_signs(): void
	{
		$path = $this->write_template('eqs_' . uniqid() . '.tpl',
			"[==== main ====]\ntext\n");

		$tpl = Templatest::read($path);
		$this->assertSame('text', (string) $tpl);
	}

	public function test_patterns_have_no_terminator(): void
	{
		// A pattern ends at the next pattern header, there is no closing
		// delimiter.  A line like "[ ==== ]" is ordinary text.
		$path = $this->write_template('noterm_' . uniqid() . '.tpl',
			"[ === main === ]\nfirst\n[ === other === ]\nsecond\n");

		$tpl = Templatest::read($path);
		$this->assertSame('first', (string) $tpl);
	}

	public function test_comment_lines_are_ignored(): void
	{
		$path = $this->write_template('comment_' . uniqid() . '.tpl',
			"[ === main === ]\n[ ==== // a comment ==== ]\nvisible\n");

		$tpl = Templatest::read($path);
		$this->assertSame('visible', (string) $tpl);
	}

	public function test_no_main_template_reports_error(): void
	{
		$path = $this->write_template('nomain_' . uniqid() . '.tpl',
			".escape html\n");

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessageMatches('/no main template found/');
		Templatest::read($path);
	}

	public function test_unknown_include_file_reports_error(): void
	{
		$path = $this->write_template('incl_' . uniqid() . '.tpl',
			".include no_such_file.tpl\n[ === main === ]\nstatic\n");

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessageMatches('/template file.*not found/');
		Templatest::read($path);
	}

	// ------------------------------------------------------------------
	// Tags
	// ------------------------------------------------------------------

	public function test_read_template_with_variable(): void
	{
		$path = $this->write_template('var_' . uniqid() . '.tpl',
			"[ === main === ]\nHello, [ ' name ' ]!\n");

		$tpl = Templatest::read($path);
		$tpl->name = 'World';

		$this->assertSame("Hello, World!\n", (string) $tpl);
	}

	public function test_variable_names_must_not_contain_underscores(): void
	{
		$path = $this->write_template('badvar_' . uniqid() . '.tpl',
			"[ === main === ]\n[ ' some_name ' ]\n");

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessageMatches("/invalid tag 'some_name'/");
		Templatest::read($path);
	}

	public function test_variable_names_must_start_with_a_letter(): void
	{
		$path = $this->write_template('badvar2_' . uniqid() . '.tpl',
			"[ === main === ]\n[ ' 1st ' ]\n");

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessageMatches("/invalid tag '1st'/");
		Templatest::read($path);
	}

	public function test_quote_count_is_cosmetic(): void
	{
		// The number of quotes does not select the kind of the tag, only the
		// content of the tag does.
		$path = $this->write_template('quotes_' . uniqid() . '.tpl',
			"[ === main === ]\n[ '' x '' ]\n");

		$tpl = Templatest::read($path);
		$tpl->x = 'X';

		$this->assertSame("X\n", (string) $tpl);
	}

	public function test_unequal_number_of_quotes_is_plain_text(): void
	{
		$path = $this->write_template('unequal_' . uniqid() . '.tpl',
			"[ === main === ]\n[ ' x '' ]\n");

		$tpl = Templatest::read($path);

		$this->assertSame("[ ' x '' ]", (string) $tpl);
	}

	public function test_read_template_with_filter(): void
	{
		$path = $this->write_template('filt_' . uniqid() . '.tpl',
			"[ === main === ]\n[ ' msg | upper ' ]\n");

		$tpl = Templatest::read($path);
		$tpl->msg = 'hello';

		$this->assertStringContainsString('HELLO', (string) $tpl);
	}

	public function test_read_template_with_pull_function(): void
	{
		$path = $this->write_template('pull_' . uniqid() . '.tpl',
			"[ === main === ]\n[ ' greet: World ' ]\n");

		$tpl = Templatest::read($path);
		$tpl->pull('greet', static fn(bool $is_block, string $loc, mixed $arg): string => 'Hi, ' . Helper::to_text($arg) . '!');

		// The main pattern is only instantiated when a value is set, so the
		// pull is not executed before that.
		$this->assertSame('', (string) $tpl);
	}

	public function test_read_template_with_pattern_call(): void
	{
		$path = $this->write_template('sub_' . uniqid() . '.tpl',
			"[ === main === ]\n[ ''' sub ''' ]\n[ === sub === ]\n- [ ' text ' ]\n");

		$tpl = Templatest::read($path);
		$tpl->sub_text = 'one';
		$tpl->sub_text = 'two';

		$result = (string) $tpl;
		$this->assertStringContainsString('- one', $result);
		$this->assertStringContainsString('- two', $result);
	}

	public function test_inline_subpattern_definition(): void
	{
		$path = $this->write_template('inline_' . uniqid() . '.tpl',
			"[ === main === ]\nhead\n[= item _ =\n\t<li>[ ' text ' ]</li>\n=]\ntail\n");

		$tpl = Templatest::read($path);
		$tpl->item_text = 'one';
		$tpl->item_text = 'two';

		$this->assertSame("head\n<li>one</li>\n<li>two</li>\ntail\n", (string) $tpl);
	}

	public function test_pattern_header_with_two_equals_signs(): void
	{
		// "[== name ==]" is a plain pattern header, not a block subpattern.
		$path = $this->write_template('blocksub_' . uniqid() . '.tpl',
			"[ === main === ]\n[ ''' box ''' ]\n[== box ==]\n<div>[ ' text ' ]</div>\n");

		$tpl = Templatest::read($path);
		$tpl->box_text = 'B';

		$this->assertSame("<div>B</div>\n", (string) $tpl);
	}

	public function test_named_inline_subpattern_definition(): void
	{
		$path = $this->write_template('namedinline_' . uniqid() . '.tpl',
			"[ === main === ]\n[= box =\n\t<div>[ ' text ' ]</div>\n=]\n");

		$tpl = Templatest::read($path);
		$tpl->box_text = 'B';

		$this->assertSame("<div>B</div>\n", (string) $tpl);
	}

	public function test_index_sugar_in_tag_name(): void
	{
		$path = $this->write_template('indexsugar_' . uniqid() . '.tpl',
			"[ === main === ]\n[ ' data.key ' ]\n");

		$tpl = Templatest::read($path);
		$tpl->data = ['key' => 'K'];

		$this->assertSame("K\n", (string) $tpl);
	}

	// ------------------------------------------------------------------
	// Setup directives
	// ------------------------------------------------------------------

	public function test_escape_directive_escapes_all_patterns(): void
	{
		$path = $this->write_template('escape_' . uniqid() . '.tpl',
			".escape html\n[ === main === ]\n[ ' msg ' ]\n");

		$tpl = Templatest::read($path);
		$tpl->msg = '<b>&"';

		$expected = htmlspecialchars('<b>&"', ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'utf-8') . "\n";

		$this->assertSame($expected, (string) $tpl);
	}

	public function test_escape_directive_for_a_single_pattern(): void
	{
		$path = $this->write_template('escapeone_' . uniqid() . '.tpl',
			".escape html sub\n[ === main === ]\n[ ''' sub ''' ]\n[ === sub === ]\n[ ' msg ' ]\n");

		$tpl = Templatest::read($path);
		$tpl->sub_msg = '<b>';

		$this->assertSame("<b>\n", (string) $tpl);
	}

	public function test_patch_directive_fills_a_variable(): void
	{
		$path = $this->write_template('patch_' . uniqid() . '.tpl',
			".patch main x patched\n[ === main === ]\nX[ ' x ' ]Y[ ' y ' ]\n");

		$tpl = Templatest::read($path);

		// The pattern is only instantiated when a value is set, the patched
		// value is part of the pattern and shows up from then on.
		$tpl->y = 'Y';

		$this->assertSame("XpatchedYY\n", (string) $tpl);
	}

	public function test_include_directive_loads_another_file(): void
	{
		$inc_name = 'included_' . uniqid() . '.tpl';

		$this->write_template($inc_name,
			"[ === included === ]\nINC[ ' v ' ]\n");

		$path = $this->write_template('inc_' . uniqid() . '.tpl',
			'.include ' . $inc_name . "\n[ === main === ]\n[ ''' included ''' ]\n");

		$tpl = Templatest::read($path);
		$tpl->included_v = 'V';

		$this->assertSame("INCV\n", (string) $tpl);
	}

	// ------------------------------------------------------------------
	// Cache
	// ------------------------------------------------------------------

	public function test_read_writes_cache_file(): void
	{
		$path = $this->write_template('cached_' . uniqid() . '.tpl',
			"[ === main === ]\nstatic\n");

		Templatest::read($path, $this->cache_dir);

		$files = glob($this->cache_dir . '/*');
		$this->assertNotEmpty($files);
	}

	public function test_read_uses_cache_on_second_call(): void
	{
		$name = 'reuse_' . uniqid() . '.tpl';
		$path = $this->write_template($name,
			"[ === main === ]\nstatic\n");

		$first = Templatest::read($path, $this->cache_dir);
		$first_string = (string) $first;

		file_put_contents($path, "[ === main === ]\nmodified\n");

		$second = Templatest::read($path, $this->cache_dir);
		$this->assertSame($first_string, (string) $second);
	}

	public function test_cache_invalidated_by_mtime(): void
	{
		$name = 'mtime_' . uniqid() . '.tpl';
		$path = $this->write_template($name,
			"[ === main === ]\nstatic\n");

		Templatest::read($path, $this->cache_dir);

		touch($path, time() + 3600);

		Templatest::reset_state();

		$tpl = Templatest::read($path, $this->cache_dir);
		$this->assertStringContainsString('static', (string) $tpl);
	}

	public function test_outdated_cache_file_is_ignored_silently(): void
	{
		if (defined('TEMPLATEST_UPSTREAM'))
		{
			$this->markTestSkipped('the original engine uses a different cache format');
		}

		$path = $this->write_template('stale_' . uniqid() . '.tpl',
			"[ === main === ]\nHello[ ' x ' ]\n");

		$cache_file = $this->cache_dir . '/' . strtr($path, '/', '@');

		// a cache file which was written by an older version of the engine,
		// it uses a list instead of named keys and has no version of its own
		file_put_contents($cache_file, (string) json_encode([
			'0'       => 'main',
			'main'    => ['file' => 0, 'line' => 1, 'chunks' => ['STALE']],
			'1'       => $path,
			'2'       => [[$path, filemtime($path)]],
			'3'       => 0,
			'version' => 0,
		]));

		$output = null;

		$warning = $this->capture_warning(function () use ($path, &$output): void {
			$tpl = Templatest::read($path, $this->cache_dir);

			$tpl->x = 'X';

			$output = (string) $tpl;
		});

		$this->assertNull($warning, 'an outdated cache file must not trigger a warning');
		$this->assertSame("HelloX\n", $output);

		// the cache file is rewritten with the current format
		$cache = json_decode((string) file_get_contents($cache_file), true);

		$this->assertIsArray($cache);
		$this->assertSame(Templatest::CODE_VERSION, $cache['version'] ?? ($cache[3] ?? null));
	}

	public function test_corrupt_cache_file_is_ignored_silently(): void
	{
		$path = $this->write_template('corrupt_' . uniqid() . '.tpl',
			"[ === main === ]\nstatic\n");

		$cache_file = $this->cache_dir . '/' . strtr($path, '/', '@');

		file_put_contents($cache_file, 'this is not a cache file');

		$output = null;

		$warning = $this->capture_warning(function () use ($path, &$output): void {
			$output = (string) Templatest::read($path, $this->cache_dir);
		});

		$this->assertNull($warning, 'a corrupt cache file must not trigger a warning');
		$this->assertSame('static', $output);
	}

	public function test_cache_file_with_foreign_layout_is_discarded(): void
	{
		if (defined('TEMPLATEST_UPSTREAM'))
		{
			$this->markTestSkipped('the original engine uses a different cache format');
		}

		$path = $this->write_template('foreign_' . uniqid() . '.tpl',
			"[ === main === ]\nstatic\n");

		Templatest::read($path, $this->cache_dir);

		$cache_file = $this->cache_dir . '/' . strtr($path, '/', '@');

		$cache = json_decode((string) file_get_contents($cache_file), true);

		$this->assertIsArray($cache);

		$patterns = $cache['patterns'] ?? null;

		$this->assertIsArray($patterns);

		// the version is the current one, but the layout of the store is not
		// the one of the current engine
		unset($patterns['main']);

		$cache['patterns'] = $patterns;

		file_put_contents($cache_file, (string) json_encode($cache));
		chmod($cache_file, 0640);

		Templatest::reset_state();

		$output = null;

		$warning = $this->capture_warning(function () use ($path, &$output): void {
			$output = (string) Templatest::read($path, $this->cache_dir);
		});

		$this->assertNull($warning, 'a cache file with a foreign layout must not trigger a warning');
		$this->assertSame('static', $output);
	}

	public function test_cache_file_is_reused(): void
	{
		if (defined('TEMPLATEST_UPSTREAM'))
		{
			$this->markTestSkipped('the original engine uses a different cache format');
		}

		$path = $this->write_template('reuse_file_' . uniqid() . '.tpl',
			"[ === main === ]\nstatic\n");

		Templatest::read($path, $this->cache_dir);

		$cache_file = $this->cache_dir . '/' . strtr($path, '/', '@');

		$cache = json_decode((string) file_get_contents($cache_file), true);

		$this->assertIsArray($cache);

		$patterns = $cache['patterns'] ?? null;

		$this->assertIsArray($patterns);

		$main = $patterns['main'] ?? null;

		$this->assertIsArray($main);

		// the compiled template is replaced by a marker, the marker shows up
		// in the output only if the cache file is really used
		$main['chunks'] = ['CACHED'];

		$patterns['main'] = $main;
		$cache['patterns'] = $patterns;

		file_put_contents($cache_file, (string) json_encode($cache));
		chmod($cache_file, 0640);

		Templatest::reset_state();

		$this->assertSame('CACHED', (string) Templatest::read($path, $this->cache_dir));
	}

	// ------------------------------------------------------------------
	// Static helpers
	// ------------------------------------------------------------------

	public function test_sanitize_strips_control_chars_except_newline(): void
	{
		// \r, \v (x0b), and \0 are stripped; \n and \t are preserved
		$this->assertSame("a\nbcd", Templatest::sanitize("a\r\nb\vc\0d"));
	}

	public function test_sanitize_preserves_newline_and_tab(): void
	{
		$this->assertSame("line1\n\tline2", Templatest::sanitize("line1\n\tline2"));
	}

	public function test_compute_prefix_returns_zero_for_no_whitespace(): void
	{
		$this->assertSame(0, Templatest::compute_prefix("abc\ndef"));
	}

	public function test_compute_prefix_finds_common_prefix(): void
	{
		$this->assertSame(4, Templatest::compute_prefix("    abc\n    def\n    ghi"));
	}

	public function test_compute_prefix_handles_mixed_indents(): void
	{
		$this->assertSame(2, Templatest::compute_prefix("  abc\n    def\n  ghi"));
	}

	public function test_compute_prefix_ignores_blank_lines(): void
	{
		$this->assertSame(2, Templatest::compute_prefix("  abc\n   \n  def"));
	}

	public function test_split_tag_splits_on_pipes(): void
	{
		$reflection = new \ReflectionClass(Templatest::class);
		$method = $reflection->getMethod('split_tag');

		$result = $method->invoke(null, 'name | upper | default "x"');
		$this->assertSame([['name'], ['upper'], ['default', 'x']], $result);
	}

	public function test_split_tag_handles_double_quoted(): void
	{
		$reflection = new \ReflectionClass(Templatest::class);
		$method = $reflection->getMethod('split_tag');

		$result = $method->invoke(null, 'upper | default "hello world"');
		$this->assertSame([['upper'], ['default', 'hello world']], $result);
	}

	public function test_split_tag_handles_single_quoted(): void
	{
		$reflection = new \ReflectionClass(Templatest::class);
		$method = $reflection->getMethod('split_tag');

		$result = $method->invoke(null, "default 'escaped\\'quote'");
		$this->assertSame([['default', "escaped'quote"]], $result);
	}

	public function test_split_tag_stops_at_comment(): void
	{
		$reflection = new \ReflectionClass(Templatest::class);
		$method = $reflection->getMethod('split_tag');

		$result = $method->invoke(null, 'upper # this is a comment');
		$this->assertSame([['upper']], $result);
	}

	public function test_split_tag_stops_at_double_slash(): void
	{
		$reflection = new \ReflectionClass(Templatest::class);
		$method = $reflection->getMethod('split_tag');

		$result = $method->invoke(null, 'upper // also a comment');
		$this->assertSame([['upper']], $result);
	}

	public function test_split_tag_without_piping(): void
	{
		$reflection = new \ReflectionClass(Templatest::class);
		$method = $reflection->getMethod('split_tag');

		$result = $method->invoke(null, 'upper | default "x"', false);
		$this->assertSame(['upper', '|', 'default', 'x'], $result);
	}
}
