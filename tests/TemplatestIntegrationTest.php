<?php

declare(strict_types=1);

namespace Templatest\Tests;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Templatest\Templatest;
use Templatest\TemplatestUser;

/**
 * Integration tests that exercise the full Templatest pipeline
 * with realistic templates combining multiple features.
 */
#[CoversNothing]
final class TemplatestIntegrationTest extends TestCase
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

	private function write_and_load(string $name, string $content): TemplatestUser
	{
		$path = $this->template_dir . '/' . $name;
		file_put_contents($path, $content);
		return Templatest::read($path);
	}

	public function test_page_like_template(): void
	{
		$tpl = $this->write_and_load('page_' . uniqid() . '.tpl',
			"[==== main ====]\n".
			"<!DOCTYPE html>\n".
			"<html>\n".
			"<head><title>['  title ' ]</title></head>\n".
			"<body>\n".
			"<h1>['  heading ' ]</h1>\n".
			"[ ''' items ''' ]\n".
			"</body>\n".
			"</html>\n".
			"[==== items ====]\n".
			"<ul>\n".
			"[ ''' item ''' ]\n".
			"</ul>\n".
			"[====]\n".
			"[==== item ====]\n".
			"<li>['  text ' ]</li>\n".
			"[====]\n"
		);

		$tpl->title           = 'My Page';
		$tpl->heading         = 'Welcome';
		$tpl->items_item_text = 'first';
		$tpl->items_item_text = 'second';

		$output = (string) $tpl;

		$this->assertStringContainsString('<title>My Page</title>', $output);
		$this->assertStringContainsString('<h1>Welcome</h1>',       $output);
		$this->assertStringContainsString('<li>first</li>',         $output);
		$this->assertStringContainsString('<li>second</li>',        $output);
	}

	public function test_filter_chain(): void
	{
		$tpl = $this->write_and_load('chain_' . uniqid() . '.tpl',
			"[==== main ====]\n['  name | upper | default \"anon\" ' ]\n[====]\n");

		$tpl->name = null;
		$this->assertStringContainsString('ANON', (string) $tpl);

		$tpl->name = 'alice';
		$this->assertStringContainsString('ALICE', (string) $tpl);
	}

	public function test_pull_and_subpattern_combined(): void
	{
		$tpl = $this->write_and_load('combo_' . uniqid() . '.tpl',
			"[==== main ====]\n".
			"[ '''''' current_time '''''' ]\n".
			"[ ''' entries ''' ]\n".
			"[==== entries ====]\n".
			"<ul>\n[ ''' entry ''' ]</ul>\n".
			"[====]\n".
			"[==== entry ====]\n".
			"<li>['  title ' ]</li>\n".
			"[====]\n"
		);

		$tpl->pull('current_time', fn() => '2024-01-15');
		$tpl->entries_entry_title = 'first';
		$tpl->entries_entry_title = 'second';

		$output = (string) $tpl;

		$this->assertStringContainsString('2024-01-15',     $output);
		$this->assertStringContainsString('<li>first</li>',  $output);
		$this->assertStringContainsString('<li>second</li>', $output);
	}

	public function test_nested_subpatterns(): void
	{
		$tpl = $this->write_and_load('nested_' . uniqid() . '.tpl',
			"[==== main ====]\n[ ''' outer ''' ]\n".
			"[==== outer ====]\n<['  tag ' ]>[ ''' inner ''' ]</['  tag ' ]>\n".
			"[==== inner ====]\ninner\n[====]\n"
		);

		$tpl->outer_tag   = 'div';
		$tpl->outer_inner = true;

		$this->assertStringContainsString('<div>',  (string) $tpl);
		$this->assertStringContainsString('</div>', (string) $tpl);
		$this->assertStringContainsString('inner',  (string) $tpl);
	}

	public function test_static_template_renders_directly(): void
	{
		$tpl = $this->write_and_load('static_' . uniqid() . '.tpl',
			"[==== main ====]\nno vars here\n[====]\n");

		$this->assertSame("no vars here\n", (string) $tpl);
	}

	public function test_clone_shares_pulls_and_filters(): void
	{
		$tpl = $this->write_and_load('share_' . uniqid() . '.tpl',
			"[==== main ====]\nMAIN\n[====]\n".
			"[==== other ====]\nOTHER\n[====]\n"
		);

		$tpl->pull('noop', fn() => '');

		$clone = $tpl->other;

		$this->assertStringContainsString('MAIN',  (string) $tpl);
		$this->assertStringContainsString('OTHER', (string) $clone);
	}

	public function test_enter_leave_chroot_prefix(): void
	{
		$tpl = $this->write_and_load('chroot_' . uniqid() . '.tpl',
			"[==== main ====]\n".
			"user: ['  user_name ' ] (age ['  user_age ' ])\n".
			"[====]\n"
		);

		$tpl->enter('user_');
		$tpl->name = 'Alice';
		$tpl->age  = 30;
		$tpl->leave();

		$output = (string) $tpl;

		$this->assertStringContainsString('Alice', $output);
		$this->assertStringContainsString('30',    $output);
		$this->assertStringContainsString('user:', $output);
	}
}