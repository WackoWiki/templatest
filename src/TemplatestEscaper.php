<?php

declare(strict_types=1);

namespace Templatest;

use Templatest\Exception\RuntimeException;

/**
 * Context aware escaping of values.
 */
class TemplatestEscaper
{
	/**
	 * Lowest common denominator as of HTML5's XML serialisation.
	 */
	private const HTML_NAMED_ENTITY_MAP = [
		34 => 'quot',		// quotation mark
		38 => 'amp',		// ampersand
		60 => 'lt',			// less-than sign
		62 => 'gt',			// greater-than sign
	];

	private string $encoding = 'utf-8';

	private string $sc_encoding = 'utf-8';

	/**
	 * Return the encoding which is currently in use.
	 */
	public function get_encoding(): string
	{
		return $this->encoding;
	}

	/**
	 * Escape a value for HTML output.
	 */
	public function escape_html(mixed $string): string
	{
		return htmlspecialchars(Helper::to_text($string), ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, $this->sc_encoding);
	}

	/**
	 * Escape a value for use inside an HTML attribute.
	 */
	public function escape_html_attr(mixed $string): string
	{
		$string = $this->to_utf8(Helper::to_text($string));

		if ($string === '' || ctype_digit($string))
		{
			return $string;
		}

		$result = preg_replace_callback(
			'/[^a-z\d,\.\-_]/iSu',
			function (array $matches): string {
				$chr = $matches[0];
				$ord = ord($chr[0]);

				/**
				 * The following replaces characters undefined in HTML with the
				 * hex entity for the Unicode replacement character.
				 */
				if (($ord <= 0x1f && $chr != "\t" && $chr != "\n" && $chr != "\r")
					|| ($ord >= 0x7f && $ord <= 0x9f)
				) {
					return '&#xFFFD;';
				}

				/**
				 * Check if the current character to escape has a name entity we should
				 * replace it with while grabbing the integer value of the character.
				 */
				if (strlen($chr) > 1)
				{
					$chr = $this->convert_encoding($chr, 'UTF-32BE', 'UTF-8');
				}

				$hex = bin2hex($chr);
				$ord = (int) hexdec($hex);

				if (isset(self::HTML_NAMED_ENTITY_MAP[$ord]))
				{
					return '&' . self::HTML_NAMED_ENTITY_MAP[$ord] . ';';
				}

				/**
				 * Per OWASP recommendations, we'll use upper hex entities
				 * for any other characters where a named entity does not exist.
				 */
				if ($ord > 255)
				{
					return sprintf('&#x%04X;', $ord);
				}

				return sprintf('&#x%02X;', $ord);
			},
			$string
		);

		return $this->from_utf8((string) $result);
	}

	/**
	 * Escape a value for use inside a JavaScript string.
	 */
	public function escape_js(mixed $string): string
	{
		$string = $this->to_utf8(Helper::to_text($string));

		if ($string === '' || ctype_digit($string))
		{
			return $string;
		}

		$result = preg_replace_callback(
			'/[^a-z\d,\._]/iSu',
			function (array $matches): string {
				$chr = $matches[0];

				if (strlen($chr) == 1)
				{
					return sprintf('\\x%02X', ord($chr));
				}

				$chr = $this->convert_encoding($chr, 'UTF-16BE', 'UTF-8');
				$hex = strtoupper(bin2hex($chr));

				if (strlen($hex) <= 4)
				{
					return sprintf('\\u%04s', $hex);
				}

				$high_surrogate = substr($hex, 0, 4);
				$low_surrogate  = substr($hex, 4, 4);

				return sprintf('\\u%04s\\u%04s', $high_surrogate, $low_surrogate);
			},
			$string
		);

		return $this->from_utf8((string) $result);
	}

	/**
	 * Escape a value for use inside an URL.
	 */
	public function escape_url(mixed $string): string
	{
		return rawurlencode(Helper::to_text($string));
	}

	/**
	 * Escape a value for use inside a CSS declaration.
	 */
	public function escape_css(mixed $string): string
	{
		$string = $this->to_utf8(Helper::to_text($string));

		if ($string === '' || ctype_digit($string))
		{
			return $string;
		}

		$result = preg_replace_callback(
			'/[^a-z\d]/iSu',
			function (array $matches): string {
				$chr = $matches[0];

				if (strlen($chr) == 1)
				{
					$ord = ord($chr);
				}
				else
				{
					$chr = $this->convert_encoding($chr, 'UTF-32BE', 'UTF-8');
					$ord = (int) hexdec(bin2hex($chr));
				}

				return sprintf('\\%X ', $ord);
			},
			$string
		);

		return $this->from_utf8((string) $result);
	}

	/**
	 * Convert a string to UTF-8.
	 */
	protected function to_utf8(string $string): string
	{
		if ($this->get_encoding() === 'utf-8')
		{
			return $string;
		}

		return $this->convert_encoding($string, 'UTF-8', $this->get_encoding());
	}

	/**
	 * Convert a string from UTF-8.
	 */
	protected function from_utf8(string $string): string
	{
		if ($this->get_encoding() === 'utf-8')
		{
			return $string;
		}

		return $this->convert_encoding($string, $this->get_encoding(), 'UTF-8');
	}

	/**
	 * Check whether a string contains valid UTF-8.
	 */
	protected function is_utf8(string $string): bool
	{
		return $string === '' || (bool) preg_match('/^./su', $string);
	}

	/**
	 * Convert a string between two encodings.
	 *
	 * @throws RuntimeException when neither iconv nor mbstring is available
	 */
	protected function convert_encoding(string $string, string $to, string $from): string
	{
		if (function_exists('iconv'))
		{
			$result = iconv($from, $to, $string);
		}
		else if (function_exists('mb_convert_encoding'))
		{
			$result = mb_convert_encoding($string, $to, $from);
		}
		else
		{
			throw new RuntimeException(
				self::class
				. ' requires either the iconv or mbstring extension to be installed'
				. ' when escaping for non UTF-8 strings.'
			);
		}

		if ($result === false)
		{
			return ''; // return non-fatal blank string on encoding errors from users
		}

		return $result;
	}
}
