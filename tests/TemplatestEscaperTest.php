<?php

declare(strict_types=1);

namespace Templatest\Tests;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Templatest\TemplatestEscaper;

#[CoversClass(TemplatestEscaper::class)]
final class TemplatestEscaperTest extends TestCase
{
	private TemplatestEscaper $escaper;

	protected function setUp(): void
	{
		$this->escaper = new TemplatestEscaper();
	}

	public function test_get_encoding_defaults_to_utf8(): void
	{
		$this->assertSame('utf-8', $this->escaper->get_encoding());
	}

	public function test_escape_html_escapes_special_chars(): void
	{
		$this->assertSame('&lt;b&gt;hi&lt;/b&gt;', $this->escaper->escape_html('<b>hi</b>'));
	}

	public function test_escape_html_escapes_quotes(): void
	{
		// PHP 8.1+ with ENT_HTML5 emits &apos; for single quotes (named entity)
		$this->assertSame('a &amp; b &apos; c &quot;', $this->escaper->escape_html("a & b ' c \""));
	}

	public function test_escape_html_casts_to_string(): void
	{
		$this->assertSame('42', $this->escaper->escape_html(42));
	}

	public function test_escape_html_substitutes_invalid_byte(): void
	{
		$result = $this->escaper->escape_html("\xC3\x28");
		$this->assertStringContainsString('�', $result);
	}

	public function test_escape_html_attr_passes_through_digits(): void
	{
		$this->assertSame('12345', $this->escaper->escape_html_attr('12345'));
	}

	public function test_escape_html_attr_passes_through_empty_string(): void
	{
		$this->assertSame('', $this->escaper->escape_html_attr(''));
	}

	public function test_escape_html_attr_encodes_unsafe_chars(): void
	{
		$result = $this->escaper->escape_html_attr('<script>');
		$this->assertStringNotContainsString('<', $result);
		$this->assertStringNotContainsString('>', $result);
	}

	public function test_escape_html_attr_replaces_control_chars(): void
	{
		$result = $this->escaper->escape_html_attr("\x01");
		$this->assertStringContainsString('&#xFFFD;', $result);
	}

	public function test_escape_html_attr_uses_named_entities(): void
	{
		$this->assertStringContainsString('&quot;', $this->escaper->escape_html_attr('"'));
		$this->assertStringContainsString('&amp;',  $this->escaper->escape_html_attr('&'));
		$this->assertStringContainsString('&lt;',   $this->escaper->escape_html_attr('<'));
		$this->assertStringContainsString('&gt;',   $this->escaper->escape_html_attr('>'));
	}

	public function test_escape_js_passes_through_digits(): void
	{
		$this->assertSame('12345', $this->escaper->escape_js('12345'));
	}

	public function test_escape_js_encodes_ascii_unsafe(): void
	{
		$result = $this->escaper->escape_js('a"b');
		$this->assertStringNotContainsString('"', $result);
		$this->assertStringContainsString('\\', $result);
	}

	public function test_escape_js_encodes_single_ascii_char_as_hex(): void
	{
		$result = $this->escaper->escape_js('<');
		$this->assertStringContainsString('\\x3C', $result);
	}

	public function test_escape_js_encodes_multibyte_as_surrogate_pair(): void
	{
		$result = $this->escaper->escape_js('😀');
		$this->assertMatchesRegularExpression('/\\\\u[0-9A-F]{4}\\\\u[0-9A-F]{4}/', $result);
	}

	public function test_escape_js_encodes_bmp_multibyte(): void
	{
		$result = $this->escaper->escape_js('é');
		$this->assertStringContainsString('\\u00E9', $result);
	}

	public function test_escape_js_passes_through_empty_string(): void
	{
		$this->assertSame('', $this->escaper->escape_js(''));
	}

	public function test_escape_url_uses_raw_url_encode(): void
	{
		$this->assertSame('hello%20world', $this->escaper->escape_url('hello world'));
		$this->assertSame('a%2Fb',        $this->escaper->escape_url('a/b'));
	}

	public function test_escape_css_passes_through_digits(): void
	{
		$this->assertSame('123', $this->escaper->escape_css('123'));
	}

	public function test_escape_css_passes_through_empty_string(): void
	{
		$this->assertSame('', $this->escaper->escape_css(''));
	}

	public function test_escape_css_encodes_characters(): void
	{
		$result = $this->escaper->escape_css('<');
		$this->assertStringNotContainsString('<', $result);
		$this->assertMatchesRegularExpression('/\\\\[0-9A-F]+ /', $result);
	}

	public function test_is_utf8_returns_true_for_empty_and_valid(): void
	{
		$reflection = new \ReflectionClass($this->escaper);
		$method = $reflection->getMethod('is_utf8');
		$method->setAccessible(true);

		$this->assertTrue($method->invoke($this->escaper, ''));
		$this->assertTrue($method->invoke($this->escaper, 'hello'));
	}

	public function test_is_utf8_detects_invalid_utf8(): void
	{
		$reflection = new \ReflectionClass($this->escaper);
		$method = $reflection->getMethod('is_utf8');
		$method->setAccessible(true);

		$this->assertFalse($method->invoke($this->escaper, "\xC3\x28"));
	}

	public function test_convert_encoding_passthrough_for_same_encoding(): void
	{
		$reflection = new \ReflectionClass($this->escaper);
		$method = $reflection->getMethod('convert_encoding');
		$method->setAccessible(true);

		$result = $method->invoke($this->escaper, 'hi', 'UTF-8', 'UTF-8');
		$this->assertSame('hi', $result);
	}
}
