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
	// ------------------------------------------------------------------
	// Path / file utilities (formerly Ut::join_path)
	// ------------------------------------------------------------------

	// join_path('/home/sts', 'dev/', './a.c')  ==> '/home/sts/dev/a.c'
	// removes .. from path - if .. is a first element in result - return FALSE
	// never emits trailing /
	public static function join_path(...$args): string|false
	{
		if (count($args) == 1 && is_array($args[0]))
		{
			$args = $args[0];
		}

		$parts		= [];
		$absolute	= -1;

		foreach ($args as $arg)
		{
			// coerce non-string scalar segments to string; skip null/false/empty
			if ($arg === null || $arg === false)
			{
				continue;
			}

			$arg = (string) $arg;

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

	// replaces Ut::serialize($data, $options = 0)
	public static function serialize_data($data, $options = 0)
	{
		if (!($text = json_encode($data, $options | JSON_UNESCAPED_SLASHES)))
		{
			// json_encode can fail due to utf8 miscoding, so fallback..
			$text = serialize($data);
		}

		return $text;
	}

	// replaces Ut::unserialize($text)
	public static function unserialize_data($text)
	{
		return
		(substr($text, 1, 1) === ':' && ctype_lower($text[0]))
		? unserialize($text)
		: json_decode($text, true);
	}

	// replaces Ut::http64_encode($data)
	public static function http64_encode($data): string
	{
		return strtr(rtrim(base64_encode($data), '='), '+/', '-_');
	}

	// ------------------------------------------------------------------
	// Empty / token helpers (formerly Ut::is_empty / Ut::random_token)
	// ------------------------------------------------------------------

	// replaces Ut::is_empty($val)
	public static function is_empty($val): bool
	{
		return $val === '' || $val === null || $val === false;
	}

	// replaces Ut::random_token($length, $complexity = 2)
	// Simple version sufficient for non-cryptographic template tokens
	public static function random_token($length = 10, $token_complexity = 2): string
	{
		static $syms = [
			'abcdefghijklmnopqrstuvwxyz',
			'ABCDEFGHIJKLMNOPQRSTUVWXYZ',
			'0123456789',
			'-_!@#%^&*(){}[]|~',
		];

		if ($token_complexity >= ($n = count($syms)))
		{
			$token_complexity = $n - 1;
		}
		else if ($token_complexity < 0)
		{
			$token_complexity = 0;
		}

		for (;;)
		{
			$used			= [];
			$token			= '';
			$complexity		= 0;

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

	// helper for random_token - simple mt_rand-based int in [min, max]
	public static function str_rand($min, $max): int
	{
		return random_int($min, $max);
	}

	// ------------------------------------------------------------------
	// URL / query encoding helpers (formerly Ut::qencode)
	// ------------------------------------------------------------------

	// replaces Ut::qencode($name, $value)
	// query uri part assignment encoder, strictly on rfc3986 3.4 charset,
	// without = and & and + (possible space) and ' (possible quote:)
	public static function qencode($name, $value): string
	{
		// RFC 3986 unreserved + sub-delims, EXCLUDING =, &, +, '
		static $rfc3986 = '#[^a-zA-Z\d._~/?:@!$()*,;-]#';
		return self::url_encode_rfc3986($rfc3986, $name) . '=' . self::url_encode_rfc3986($rfc3986, $value);
	}

	// helper for qencode
	private static function url_encode_rfc3986($regex, $text)
	{
		if (empty($text))
		{
			return '';
		}

		// is_array() hack is for some strange php behaviour calling callback
		// with ['x'] instead of 'x' when matching single non-ascii char, i.e. russian letter
		return preg_replace_callback(
			$regex,
			function ($ch)
			{
				if (is_array($ch)) $ch = $ch[0];
				if (strlen($ch) == 1) return '%' . bin2hex($ch);
		},
		(string) $text);
	}

	// ------------------------------------------------------------------
	// Stringify / debugging helpers (formerly Ut::stringify / Diag::dbg)
	// ------------------------------------------------------------------

	// replaces Ut::stringify($x, $compact = 0, $full = 1)
	// can be safely used json-alike:
	//		$str = stringify($some, 1, 0); // $full set to 0 to return false if non-serializable data found
	//		if ($str === false) error, some non-serializable types found
	//		$some = eval("return $str;")
	public static function stringify($x, $compact = 0, $full = 1)
	{
		if (is_null($x))				return 'NULL';
		if (is_bool($x))				return $x? 'true' : 'false';
		if (is_int($x) || is_float($x)) return (string) $x;
		if (is_array($x))
		{
			$array = [];
			$i = 0;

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
					$k = self::stringify($k);
				}

				$array[] = $k . ($compact? '=>' : ' => ') . $v;
			}

			return '[' . implode(($compact? ',' : ', '), $array) . ']';
		}

		if (is_string($x))
		{
			if (preg_match('/[\x00-\x1f\x7f]/', $x))
			{
				return '"' . addcslashes($x, "\0..\37\"\\$") . '"';
			}
			else
			{
				return "'" . preg_replace('/\\\\(?=[\\\\\'])|\\\\$|\'/', '\\\\\\0', $x) . "'";
			}
		}

		if (!$full)						return false;
		if (is_object($x))				return '*CLASS:' . get_class($x) . '*';
		if (is_resource($x))			return '*RESOURCE:' . get_resource_type($x) . '*';

		return '*UNKNOWN*';
	}

	// replaces Diag::dbg() — uses error_log, fully standalone
	// accepts variable args like Ut::dbg()
	public static function dbg(...$args): void
	{
		foreach ($args as &$arg)
		{
			if (!is_string($arg) || $arg === '' || preg_match('/[\x00-\x1f\x7f]/', $arg))
			{
				$arg = self::stringify($arg);
			}
		}

		// caller location — best-effort, falls back to empty
		$trace	= debug_backtrace();
		$callee	= (str_contains($trace[0]['file'], __FILE__)) ? ($trace[1] ?? []) : ($trace[0] ?? []);
		$dir	= dirname(__FILE__, 2) . '/';
		$tag	= ((isset($callee['file']) && isset($callee['line']))
			? str_replace($dir, '', $callee['file']) . ':' . $callee['line'] . ': '
			: '');

		@file_put_contents('DEBUG', date('ymdHis ') . $tag . implode(' ', $args) . "\n", FILE_APPEND);
	}

	// ------------------------------------------------------------------
	// Diagnostics / caller-location helpers (formerly Ut::callee)
	// ------------------------------------------------------------------

	// replaces Ut::callee($class_filter)
	// helper for error diags in classes: return file:line from where class method called from out of class
	public static function callee($class_filter): string
	{
		$bt		= debug_backtrace();
		$dir	= dirname(__FILE__, 2) . '/';
		$res	= '?';

		// sanitise pattern to avoid fnmatch() complaining about null bytes / non-strings
		$class_filter = (string) $class_filter;

		foreach ($bt as $frame)
		{
			$class = (string) ($frame['class'] ?? '');
			// strip any null bytes that may have leaked through
			$class = str_replace("\0", '', $class);

			if ($class !== '' && @fnmatch($class_filter, $class) && isset($frame['file']))
			{
				$res = str_replace($dir, '', $frame['file']) . ':' . $frame['line'];
			}
		}

		return $res;
	}
}
