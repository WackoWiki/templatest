<?php

declare(strict_types=1);

namespace Templatest\Tests;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Templatest\Templatest;
use Templatest\TemplatestUser;

#[CoversClass(Templatest::class)]
final class TemplatestTest extends TestCase
{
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
			foreach (glob($this->cache_dir . '/*') as $file)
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

	public function test_read_static_template(): void
	{
		$path = $this->write_template('static_' . uniqid() . '.tpl',
			"[==== main ====]\njust static text\n[====]\n");

		$tpl = Templatest::read($path);
		$this->assertInstanceOf(TemplatestUser::class, $tpl);
		$this->assertSame("just static text\n", (string) $tpl);
	}

	public function test_read_template_with_variable(): void
	{
		$path = $this->write_template('var_' . uniqid() . '.tpl',
			"[==== main ====]\nHello, ['  name ' ]!\n[====]\n");

		$tpl = Templatest::read($path);
		$tpl->name = 'World';

		$this->assertSame("Hello, World!\n", (string) $tpl);
	}

	public function test_read_template_with_escaping_default_raw(): void
	{
		$path = $this->write_template('esc_' . uniqid() . '.tpl',
			"[==== main ====]\n['  msg ' ]\n[====]\n");

		$tpl = Templatest::read($path);
		$tpl->msg = '<b>x</b>';

		$this->assertStringContainsString('<b>x</b>', (string) $tpl);
	}

	public function test_read_template_with_subpattern(): void
	{
		$path = $this->write_template('sub_' . uniqid() . '.tpl',
			"[==== main ====]\n[ ''' list ''' ]\n[==== list ====]\n[ ''' item ''' ]\n[====]\n[==== item ====]\n- ['  text ' ]\n[====]\n");

		$tpl = Templatest::read($path);
		$tpl->list->item->text = 'one';
		$tpl->list->item->text = 'two';

		$result = (string) $tpl;
		$this->assertStringContainsString('- one', $result);
		$this->assertStringContainsString('- two', $result);
	}

	public function test_read_template_with_filter(): void
	{
		$path = $this->write_template('filt_' . uniqid() . '.tpl',
			"[==== main ====]\n['  msg | upper ' ]\n[====]\n");

		$tpl = Templatest::read($path);
		$tpl->msg = 'hello';

		$this->assertStringContainsString('HELLO', (string) $tpl);
	}

	public function test_read_template_with_pull_function(): void
	{
		$path = $this->write_template('pull_' . uniqid() . '.tpl',
			"[==== main ====]\n[ '''''' greet: World '''''' ]\n[====]\n");

		$tpl = Templatest::read($path);
		$tpl->pull('greet', function ($is_block, $loc, $arg)
		{
			return "Hi, {$arg}!";
		});

		$this->assertStringContainsString('Hi, World!', (string) $tpl);
	}

	public function test_read_writes_cache_file(): void
	{
		$path = $this->write_template('cached_' . uniqid() . '.tpl',
			"[==== main ====]\nstatic\n[====]\n");

		Templatest::read($path, $this->cache_dir);

		$files = glob($this->cache_dir . '/*');
		$this->assertNotEmpty($files);
	}

	public function test_read_uses_cache_on_second_call(): void
	{
		$name = 'reuse_' . uniqid() . '.tpl';
		$path = $this->write_template($name,
			"[==== main ====]\nstatic\n[====]\n");

		$first = Templatest::read($path, $this->cache_dir);
		$first_string = (string) $first;

		file_put_contents($path, "[==== main ====]\nmodified\n[====]\n");

		$second = Templatest::read($path, $this->cache_dir);
		$this->assertSame($first_string, (string) $second);
	}

	public function test_cache_invalidated_by_mtime(): void
	{
		$name = 'mtime_' . uniqid() . '.tpl';
		$path = $this->write_template($name,
			"[==== main ====]\nstatic\n[====]\n");

		Templatest::read($path, $this->cache_dir);

		touch($path, time() + 3600);

		$tpl = Templatest::read($path, $this->cache_dir);
		$this->assertStringContainsString('static', (string) $tpl);
	}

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
		$method->setAccessible(true);

		$result = $method->invoke(null, 'name | upper | default "x"');
		$this->assertCount(3, $result);
		$this->assertSame(['name'],         $result[0]);
		$this->assertSame(['upper'],        $result[1]);
		$this->assertSame(['default', 'x'], $result[2]);
	}

	public function test_split_tag_handles_double_quoted(): void
	{
		$reflection = new \ReflectionClass(Templatest::class);
		$method = $reflection->getMethod('split_tag');
		$method->setAccessible(true);

		$result = $method->invoke(null, 'upper | default "hello world"');
		$this->assertSame('hello world', $result[1][1]);
	}

	public function test_split_tag_handles_single_quoted(): void
	{
		$reflection = new \ReflectionClass(Templatest::class);
		$method = $reflection->getMethod('split_tag');
		$method->setAccessible(true);

		$result = $method->invoke(null, "default 'escaped\\'quote'");
		$this->assertSame("escaped'quote", $result[0][1]);
	}

	public function test_split_tag_stops_at_comment(): void
	{
		$reflection = new \ReflectionClass(Templatest::class);
		$method = $reflection->getMethod('split_tag');
		$method->setAccessible(true);

		$result = $method->invoke(null, 'upper # this is a comment');
		$this->assertCount(1, $result);
		$this->assertSame(['upper'], $result[0]);
	}

	public function test_split_tag_stops_at_double_slash(): void
	{
		$reflection = new \ReflectionClass(Templatest::class);
		$method = $reflection->getMethod('split_tag');
		$method->setAccessible(true);

		$result = $method->invoke(null, 'upper // also a comment');
		$this->assertCount(1, $result);
	}

	public function test_split_tag_without_piping(): void
	{
		$reflection = new \ReflectionClass(Templatest::class);
		$method = $reflection->getMethod('split_tag');
		$method->setAccessible(true);

		$result = $method->invoke(null, 'upper | default "x"', false);
		$this->assertIsArray($result);
		$this->assertContains('upper', $result);
		$this->assertContains('|',     $result);
	}

	public function test_unknown_include_file_reports_error(): void
	{
		$path = $this->write_template('incl_' . uniqid() . '.tpl',
			".include no_such_file.tpl\n[==== main ====]\nstatic\n[====]\n");

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessageMatches('/template file.*not found/');
		Templatest::read($path);
	}

	public function test_no_main_template_reports_error(): void
	{
		$path = $this->write_template('nomain_' . uniqid() . '.tpl',
			".escape html\n");

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessageMatches('/no main template found/');
		Templatest::read($path);
	}
}
