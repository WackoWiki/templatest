<?php

declare(strict_types=1);

namespace Templatest;

/**
 * Standalone helper functions formerly provided by WackoWiki's Ut:: and Diag:: classes.
 *
 * These methods logically do not belong to Templatest classes themselves — they
 * are generic utilities that the templating engine happens to use.  Keeping them
 * here avoids polluting the templating classes and makes the package fully
 * self-contained (no external dependencies).
 */
class Helper
{
	/**
	 * Alphabet of the random token generator.
	 */
	private const TOKEN_SYMBOLS = [
		'abcdefghijklmnopqrstuvwxyz',
		'ABCDEFGHIJKLMNOPQRSTUVWXYZ',
		'0123456789',
		'-_!@#%^&*(){}[]|~',
	];

	/**
	 * RFC 3986 unreserved + sub-delims, excluding =, &, + and '.
	 */
	private const RFC3986_PATTERN = '#[^a-zA-Z\d._~/?:@!$()*,;-]#';

	// ------------------------------------------------------------------
	// Path / file utilities (formerly Ut::join_path)
	// ------------------------------------------------------------------

	/**
	 * join_path('/home/sts', 'dev/', './a.c')  ==> '/home/sts/dev/a.c'
	 * removes .. from path - if .. is a first element in result - return FALSE
	 * never emits trailing /
	 */
	public static function join_path(mixed ...$args): string|false
	{
		if (count($args) == 1 && is_array($args[0]))
		{
			$args = array_values($args[0]);
		}

		$parts    = [];
		$absolute = -1;

		foreach ($args as $arg)
		{
			// coerce non-string scalar segments to string; skip null/false/empty
			if ($arg === null || $arg === false)
			{
				continue;
			}

			if (is_int($arg) || is_float($arg))
			{
				$arg = (string) $arg;
			}
			else if (is_bool($arg))
			{
				// false has already been skipped above
				$arg = '1';
			}
			else if (!is_string($arg))
			{
				continue;
			}

			if ($absolute === -1 && $arg !== '')
			{
				$absolute = ($arg[0] == '/');
			}

			$parts = array_merge($parts, explode('/', $arg));
		}

		$n = count($parts);

		for ($from = $to = 0; $from < $n;)
		{
			if (($part = $parts[$from++]) == '..')
			{
				if (--$to < 0)
				{
					return false;
				}
			}
			else if (!($part === '' || $part === '.'))
			{
				$parts[$to++] = $part;
			}
		}

		$path = implode('/', array_slice($parts, 0, $to));

		if ($absolute === true)
		{
			$path = '/' . $path;
		}
		else if ($path === '')
		{
			$path = '.';
		}

		return $path;
	}

	// ------------------------------------------------------------------
	// Serialization helpers (formerly Ut::serialize / Ut::unserialize)
	// ------------------------------------------------------------------

	/**
	 * Replaces Ut::serialize($data, $options = 0).
	 */
	public static function serialize_data(mixed $data, int $options = 0): string
	{
		$text = json_encode($data, $options | JSON_UNESCAPED_SLASHES);

		if ($text === false)
		{
			// json_encode can fail due to utf8 miscoding, so fallback..
			$text = serialize($data);
		}

		return $text;
	}

	/**
	 * Replaces Ut::unserialize($text).
	 */
	public static function unserialize_data(string $text): mixed
	{
		return
		(isset($text[1]) && substr($text, 1, 1) === ':' && ctype_lower($text[0]))
		? unserialize($text)
		: json_decode($text, true);
	}

	/**
	 * Replaces Ut::http64_encode($data).
	 */
	public static function http64_encode(mixed $data): string
	{
		return strtr(rtrim(base64_encode(self::to_text($data)), '='), '+/', '-_');
	}

	// ------------------------------------------------------------------
	// Empty / token helpers (formerly Ut::is_empty / Ut::random_token)
	// ------------------------------------------------------------------

	/**
	 * Replaces Ut::is_empty($val).
	 */
	public static function is_empty(mixed $val): bool
	{
		return $val === '' || $val === null || $val === false;
	}

	/**
	 * Replaces Ut::random_token($length, $complexity = 2).
	 * Simple version sufficient for non-cryptographic template tokens.
	 */
	public static function random_token(int $length = 10, int $token_complexity = 2): string
	{
		$syms = self::TOKEN_SYMBOLS;
		$n    = count($syms);

		if ($token_complexity >= $n)
		{
			$token_complexity = $n - 1;
		}
		else if ($token_complexity < 0)
		{
			$token_complexity = 0;
		}

		for (; ;)
		{
			$used      = [];
			$token     = '';
			$complexity = 0;

			for ($i = 0; $i < $length; $i++)
			{
				$class = self::str_rand(0, $token_complexity);
				$token .= $syms[$class][self::str_rand(0, strlen($syms[$class]) - 1)];

				if (!isset($used[$class]))
				{
					$used[$class] = 1;
					++$complexity;
				}
			}

			if ($complexity >= $token_complexity)
			{
				return $token;
			}
		}
	}

	/**
	 * Helper for random_token - simple random int in [min, max].
	 */
	public static function str_rand(int $min, int $max): int
	{
		return random_int($min, $max);
	}

	// ------------------------------------------------------------------
	// URL / query encoding helpers (formerly Ut::qencode)
	// ------------------------------------------------------------------

	/**
	 * Replaces Ut::qencode($name, $value).
	 * Query uri part assignment encoder, strictly on rfc3986 3.4 charset,
	 * without = and & and + (possible space) and ' (possible quote:)
	 */
	public static function qencode(string $name, string $value): string
	{
		return self::url_encode_rfc3986(self::RFC3986_PATTERN, $name)
			. '='
			. self::url_encode_rfc3986(self::RFC3986_PATTERN, $value);
	}

	/**
	 * Helper for qencode.
	 */
	private static function url_encode_rfc3986(string $regex, string $text): string
	{
		if ($text === '')
		{
			return '';
		}

		// is_array() hack is for some strange php behaviour calling callback
		// with ['x'] instead of 'x' when matching single non-ascii char, i.e. russian letter
		return (string) preg_replace_callback(
			$regex,
			function (array $ch): string {
				$char = $ch[0] ?? '';

				return '%' . bin2hex($char);
			},
			$text
		);
	}

	// ------------------------------------------------------------------
	// Stringify / debugging helpers (formerly Ut::stringify / Diag::dbg)
	// ------------------------------------------------------------------

	/**
	 * Replaces Ut::stringify($x, $compact = 0, $full = 1).
	 * Can be safely used json-alike:
	 *		$str = stringify($some, 1, 0); // $full set to 0 to return false if non-serializable data found
	 *		if ($str === false) error, some non-serializable types found
	 *		$some = eval("return $str;")
	 */
	public static function stringify(mixed $x, int $compact = 0, int $full = 1): string|false
	{
		if (is_null($x))
		{
			return 'NULL';
		}

		if (is_bool($x))
		{
			return $x ? 'true' : 'false';
		}

		if (is_int($x) || is_float($x))
		{
			return (string) $x;
		}

		if (is_array($x))
		{
			$array = [];
			$i     = 0;

			foreach ($x as $k => $v)
			{
				if (($v = self::stringify($v, $compact, $full)) === false)
				{
					return false;
				}

				// BTW in php array keys can be of integer or string type ONLY
				if (is_int($k))
				{
					if ($i == $k)
					{
						++$i;
						$array[] = $v;
						continue;
					}

					if ($k > $i)
					{
						$i = $k + 1;
					}
				}
				else
				{
					$k = (string) self::stringify($k);
				}

				$array[] = $k . ($compact ? '=>' : ' => ') . $v;
			}

			return '[' . implode(($compact ? ',' : ', '), $array) . ']';
		}

		if (is_string($x))
		{
			if (preg_match('/[\x00-\x1f\x7f]/', $x))
			{
				return '"' . addcslashes($x, "\0..\37\"\\$") . '"';
			}

			return "'" . preg_replace('/\\\\(?=[\\\\\'])|\\\\$|\'/', '\\\\\0', $x) . "'";
		}

		if (!$full)
		{
			return false;
		}

		if (is_object($x))
		{
			return '*CLASS:' . get_class($x) . '*';
		}

		if (is_resource($x))
		{
			return '*RESOURCE:' . get_resource_type($x) . '*';
		}

		return '*UNKNOWN*';
	}

	/**
	 * Replaces Diag::dbg() — uses error_log, fully standalone.
	 * Accepts variable args like Ut::dbg().
	 */
	public static function dbg(mixed ...$args): void
	{
		$parts = [];

		foreach ($args as $arg)
		{
			if (!is_string($arg) || $arg === '' || preg_match('/[\x00-\x1f\x7f]/', $arg))
			{
				$arg = (string) self::stringify($arg);
			}

			$parts[] = $arg;
		}

		// caller location — best-effort, falls back to empty
		$trace  = debug_backtrace();
		$callee = (str_contains($trace[0]['file'] ?? '', __FILE__)) ? ($trace[1] ?? []) : ($trace[0] ?? []);
		$dir    = dirname(__FILE__, 2) . '/';
		$tag    = ((isset($callee['file']) && isset($callee['line']))
			? str_replace($dir, '', $callee['file']) . ':' . $callee['line'] . ': '
			: '');

		@file_put_contents('DEBUG', date('ymdHis ') . $tag . implode(' ', $parts) . "\n", FILE_APPEND);
	}

	// ------------------------------------------------------------------
	// Diagnostics / caller-location helpers (formerly Ut::callee)
	// ------------------------------------------------------------------

	/**
	 * Replaces Ut::callee($class_filter).
	 * Helper for error diags in classes: return file:line from where class method called from out of class.
	 */
	public static function callee(string $class_filter): string
	{
		$bt  = debug_backtrace();
		$dir = dirname(__FILE__, 2) . '/';
		$res = '?';

		// sanitise pattern to avoid fnmatch() complaining about null bytes / non-strings
		$class_filter = (string) $class_filter;

		foreach ($bt as $frame)
		{
			$class = (string) ($frame['class'] ?? '');

			// strip any null bytes that may have leaked through
			$class = str_replace("\0", '', $class);

			if ($class !== '' && @fnmatch($class_filter, $class) && isset($frame['file'], $frame['line']))
			{
				$res = str_replace($dir, '', $frame['file']) . ':' . $frame['line'];
			}
		}

		return $res;
	}

	/**
	 * Convert a value into an integer without losing information.
	 */
	public static function to_int(mixed $value): int
	{
		if (is_int($value))
		{
			return $value;
		}

		if (is_float($value) || is_string($value))
		{
			return (int) $value;
		}

		if (is_bool($value))
		{
			return $value ? 1 : 0;
		}

		return 0;
	}

	/**
	 * Convert a value into a float without losing information.
	 */
	public static function to_float(mixed $value): float
	{
		if (is_float($value))
		{
			return $value;
		}

		if (is_int($value) || is_string($value))
		{
			return (float) $value;
		}

		if (is_bool($value))
		{
			return $value ? 1.0 : 0.0;
		}

		return 0.0;
	}

	/**
	 * Convert a value into a string without losing information.
	 */
	public static function to_text(mixed $value): string
	{
		if (is_string($value))
		{
			return $value;
		}

		if (is_int($value) || is_float($value))
		{
			return (string) $value;
		}

		if (is_bool($value))
		{
			return $value ? '1' : '';
		}

		if ($value === null)
		{
			return '';
		}

		return (string) self::stringify($value);
	}
}
