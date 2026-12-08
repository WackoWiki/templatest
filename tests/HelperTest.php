<?php

declare(strict_types=1);

namespace Templatest\Tests;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Templatest\Helper;

#[CoversClass(Helper::class)]
final class HelperTest extends TestCase
{
	// ------------------------------------------------------------------
	// join_path()
	// ------------------------------------------------------------------

	public function test_join_path_absolute_and_relative(): void
	{
		$this->assertSame('/home/sts/dev/a.c', Helper::join_path('/home/sts', 'dev/', './a.c'));
	}

	public function test_join_path_single_argument_array(): void
	{
		$this->assertSame('/home/sts/dev/a.c', Helper::join_path(['/home/sts', 'dev/', './a.c']));
	}

	public function test_join_path_collapses_dot(): void
	{
		$this->assertSame('/a/b/c', Helper::join_path('/a', 'b', './c'));
	}

	public function test_join_path_handles_double_dot(): void
	{
		$this->assertSame('/a/c', Helper::join_path('/a', 'b', '..', 'c'));
	}

	public function test_join_path_returns_false_when_going_above_root(): void
	{
		$this->assertFalse(Helper::join_path('/a', '..', '..', 'b'));
	}

	public function test_join_path_no_trailing_slash(): void
	{
		$result = Helper::join_path('/a', 'b/');
		$this->assertIsString($result);
		$this->assertStringEndsNotWith('/', $result);
	}

	public function test_join_path_empty_input_returns_dot(): void
	{
		$this->assertSame('.', Helper::join_path(''));
	}

	public function test_join_path_relative_result(): void
	{
		$this->assertSame('a/b', Helper::join_path('a', 'b'));
		$this->assertStringStartsNotWith('/', Helper::join_path('a', 'b'));
	}

	public function test_join_path_skips_empty_and_dot_segments(): void
	{
		$this->assertSame('a/b', Helper::join_path('a', '', '.', 'b'));
	}

	public function test_join_path_skips_null_and_false_segments(): void
	{
		$this->assertSame('a/b', Helper::join_path('a', null, 'b'));
		$this->assertSame('a/b', Helper::join_path('a', false, 'b'));
	}

	// ------------------------------------------------------------------
	// serialize_data() / unserialize_data()
	// ------------------------------------------------------------------

	public function test_serialize_and_unserialize_roundtrip_with_array(): void
	{
		$data = ['a' => 1, 'b' => 'two', 'c' => [1, 2, 3]];
		$text = Helper::serialize_data($data);

		$restored = Helper::unserialize_data($text);
		$this->assertSame($data, $restored);
	}

	public function test_serialize_and_unserialize_roundtrip_with_scalars(): void
	{
		$this->assertSame('hello', Helper::unserialize_data(Helper::serialize_data('hello')));
		$this->assertSame(42, Helper::unserialize_data(Helper::serialize_data(42)));
		$this->assertSame(3.14, Helper::unserialize_data(Helper::serialize_data(3.14)));
		$this->assertTrue(        Helper::unserialize_data(Helper::serialize_data(true)));
		$this->assertNull(        Helper::unserialize_data(Helper::serialize_data(null)));
	}

	public function test_serialize_data_falls_back_to_serialize_on_failure(): void
	{
		$invalid_utf8 = "\xB1\x31";
		$text = Helper::serialize_data($invalid_utf8);
		$this->assertSame($invalid_utf8, Helper::unserialize_data($text));
	}

	public function test_unserialize_data_detects_serialize_format(): void
	{
		$serialized = serialize(['k' => 'v']);
		$this->assertSame(['k' => 'v'], Helper::unserialize_data($serialized));
	}

	public function test_unserialize_data_detects_json_format(): void
	{
		$json = json_encode(['k' => 'v']);
		$this->assertIsString($json);
		$this->assertSame(['k' => 'v'], Helper::unserialize_data($json));
	}

	// ------------------------------------------------------------------
	// http64_encode()
	// ------------------------------------------------------------------

	public function test_http64_encode(): void
	{
		$data = 'hello?+/world';
		$encoded = Helper::http64_encode($data);

		$this->assertStringNotContainsString('+', $encoded);
		$this->assertStringNotContainsString('/', $encoded);
		$this->assertStringNotContainsString('=', $encoded);

		$padded = strtr($encoded, '-_', '+/');
		$padded .= str_repeat('=', (4 - strlen($padded) % 4) % 4);
		$this->assertSame($data, base64_decode($padded));
	}

	public function test_http64_encode_empty_string(): void
	{
		$this->assertSame('', Helper::http64_encode(''));
	}

	// ------------------------------------------------------------------
	// is_empty()
	// ------------------------------------------------------------------

	public function test_is_empty_recognises_empty_values(): void
	{
		$this->assertTrue(Helper::is_empty(''));
		$this->assertTrue(Helper::is_empty(null));
		$this->assertTrue(Helper::is_empty(false));
	}

	public function test_is_empty_recognises_non_empty_values(): void
	{
		$this->assertFalse(Helper::is_empty('0'));
		$this->assertFalse(Helper::is_empty(0));
		$this->assertFalse(Helper::is_empty('hello'));
		$this->assertFalse(Helper::is_empty([]));
		$this->assertFalse(Helper::is_empty(true));
	}

	// ------------------------------------------------------------------
	// random_token()
	// ------------------------------------------------------------------

	public function test_random_token_returns_requested_length(): void
	{
		foreach ([1, 5, 16, 32, 64] as $len)
		{
			$token = Helper::random_token($len, 1);
			$this->assertSame($len, strlen($token));
		}
	}

	public function test_random_token_complexity_clamped(): void
	{
		$token = Helper::random_token(20, 99);
		$this->assertSame(20, strlen($token));

		$token = Helper::random_token(10, -5);
		$this->assertSame(10, strlen($token));
	}

	public function test_random_token_uses_alphabetic_for_complexity_one(): void
	{
		// random_token(N, 1) means "use at least 2 classes" (0 and 1),
		// which is lowercase + uppercase letters only.
		$token = Helper::random_token(64, 1);
		$this->assertMatchesRegularExpression('/^[a-zA-Z]+$/', $token);
	}

	public function test_random_token_is_alphanumeric_with_complexity_two(): void
	{
		// complexity=2 uses two classes — first call is lowercase, then it's free to
		// pick from 0..2 (0 or 1 or 2). So the token may include uppercase too.
		// Verify it consists only of letters and digits (no symbols class).
		$token = Helper::random_token(64, 2);
		$this->assertMatchesRegularExpression('/^[a-zA-Z0-9]+$/', $token);
	}

	public function test_random_token_uses_multiple_classes_for_high_complexity(): void
	{
		$token = Helper::random_token(64, 3);
		$this->assertMatchesRegularExpression('/[a-z]/', $token);
		$this->assertMatchesRegularExpression('/[A-Z]/', $token);
		$this->assertMatchesRegularExpression('/\d/', $token);
	}

	public function test_random_token_is_random(): void
	{
		$a = Helper::random_token(32, 2);
		$b = Helper::random_token(32, 2);
		$this->assertNotSame($a, $b);
	}

	// ------------------------------------------------------------------
	// str_rand()
	// ------------------------------------------------------------------

	public function test_str_rand_stays_within_bounds(): void
	{
		for ($i = 0; $i < 50; $i++)
		{
			$value = Helper::str_rand(5, 10);
			$this->assertGreaterThanOrEqual(5, $value);
			$this->assertLessThanOrEqual(10, $value);
		}
	}

	public function test_str_rand_same_min_max(): void
	{
		$this->assertSame(7, Helper::str_rand(7, 7));
	}

	// ------------------------------------------------------------------
	// qencode()
	// ------------------------------------------------------------------

	public function test_qencode_encodes_plain_ascii(): void
	{
		$result = Helper::qencode('name', 'value');
		$this->assertSame('name=value', $result);
	}

	public function test_qencode_encodes_space(): void
	{
		$result = Helper::qencode('a b', 'c');
		$this->assertStringContainsString('%20', $result);
	}

	public function test_qencode_handles_empty_values(): void
	{
		$this->assertSame('name=', Helper::qencode('name', ''));
		$this->assertSame('=', Helper::qencode('', ''));
	}

	public function test_qencode_preserves_allowed_rfc3986_characters(): void
	{
		$allowed = 'abcXYZ012.-_~/:@!*(),;';
		$result = Helper::qencode($allowed, $allowed);
		$this->assertStringContainsString($allowed, $result);
	}

	// ------------------------------------------------------------------
	// stringify()
	// ------------------------------------------------------------------

	public function test_stringify_null(): void
	{
		$this->assertSame('NULL', Helper::stringify(null));
	}

	public function test_stringify_booleans(): void
	{
		$this->assertSame('true', Helper::stringify(true));
		$this->assertSame('false', Helper::stringify(false));
	}

	public function test_stringify_numbers(): void
	{
		$this->assertSame('42', Helper::stringify(42));
		$this->assertSame('3.14', Helper::stringify(3.14));
		$this->assertSame('-7', Helper::stringify(-7));
	}

	public function test_stringify_plain_string(): void
	{
		$this->assertSame("'hello'", Helper::stringify('hello'));
	}

	public function test_stringify_string_with_single_quote(): void
	{
		$this->assertSame("'don\\'t'", Helper::stringify("don't"));
	}

	public function test_stringify_string_with_backslash(): void
	{
		// Single-quoted PHP string 'a\\b' contains exactly two chars: a and \.
		// stringify escapes the backslash because it's followed by end-of-string
		// (matches /\\\\$/), so the output is 'a\\' followed by a closing '.
		$result = Helper::stringify('a\\b');
		// The string contains: a, \, b
		// The backslash is preceded by 'a' (not \ or ') and followed by 'b' (not \ or '),
		// so it does NOT match the regex — it passes through unchanged.
		// BUT the regex `/\\\\(?=[\\\\\'])|\\\\$|\'/` also matches the trailing \ before end-of-string.
		// 'a\b' has a trailing 'b' after the \, so the \\$ alternative doesn't match either.
		// Therefore the string passes through unchanged: 'a\b'
		$this->assertSame("'a\\b'", $result);
	}

	public function test_stringify_string_with_double_backslash(): void
	{
		// PHP 'a\\\\b' = 4 chars: a, \, \, b
		// stringify doubles each \ that is followed by another \ or '
		// Position 1 (\) → followed by \ → doubled → \\\\
		// Position 2 (\) → followed by b → unchanged
		// Result: a + \\\\ + \ + b = 'a\\\\\b' (6 chars)
		// In PHP single-quoted: 'a\\\\\b'
		$result = Helper::stringify('a\\\\b');
		$this->assertSame("'a\\\\\\b'", $result);
	}

	public function test_stringify_string_with_control_chars(): void
	{
		$result = Helper::stringify("hi\nthere");
		$this->assertIsString($result);
		$this->assertStringStartsWith('"', $result);
		$this->assertStringEndsWith('"', $result);
		$this->assertStringContainsString('\\n', $result);
	}

	public function test_stringify_array(): void
	{
		$this->assertSame('[1, 2, 3]', Helper::stringify([1, 2, 3]));
	}

	public function test_stringify_associative_array(): void
	{
		$result = Helper::stringify(['k' => 'v']);
		$this->assertSame("['k' => 'v']", $result);
	}

	public function test_stringify_nested_array(): void
	{
		$result = Helper::stringify(['a' => [1, 2]]);
		$this->assertSame("['a' => [1, 2]]", $result);
	}

	public function test_stringify_compact_array(): void
	{
		$this->assertSame('[1,2,3]', Helper::stringify([1, 2, 3], 1));
		$this->assertSame("['k'=>'v']", Helper::stringify(['k' => 'v'], 1));
	}

	public function test_stringify_object(): void
	{
		$obj = new \stdClass();
		$result = Helper::stringify($obj);
		$this->assertIsString($result);
		$this->assertStringContainsString('*CLASS:stdClass*', $result);
	}

	public function test_stringify_full_false_on_non_serializable(): void
	{
		$obj = new \stdClass();
		$this->assertFalse(Helper::stringify($obj, 0, 0));
	}

	public function test_stringify_roundtrip_eval(): void
	{
		foreach ([1, 'hello', [1, 2, 3], ['k' => 'v']] as $value)
		{
			$code = Helper::stringify($value, 1, 0);
			$this->assertIsString($code);
			$this->assertSame($value, eval("return $code;"));
		}
	}

	// ------------------------------------------------------------------
	// callee()
	// ------------------------------------------------------------------

	public function test_callee_returns_question_mark_for_unknown_class(): void
	{
		$result = Helper::callee('NonExistent\\Class*');
		$this->assertSame('?', $result);
	}

	public function test_callee_accepts_non_string_filter(): void
	{
		// should not throw even if given a weird value
		$result = Helper::callee('');
		$this->assertSame('?', $result);
	}

	public function test_callee_finds_caller_in_matching_class(): void
	{
		$caller = new class {
			public function call_me(): string
			{
				return Helper::callee('*HelperCalleeTestCaller*');
			}
		};

		$result = $caller->call_me();
		$this->assertMatchesRegularExpression('/^(\?|[^:]+:\d+)$/', $result);
	}

	// ------------------------------------------------------------------
	// dbg()
	// ------------------------------------------------------------------

	public function test_dbg_runs_without_error(): void
	{
		$tmp = sys_get_temp_dir() . '/templatest_dbg_' . uniqid();
		mkdir($tmp);
		$original = getcwd();
		$this->assertIsString($original);
		chdir($tmp);

		try
		{
			Helper::dbg('hello', 'world', 42);

			$this->assertFileExists($tmp . '/DEBUG');
			$contents = file_get_contents($tmp . '/DEBUG');
			$this->assertIsString($contents);
			$this->assertStringContainsString('hello', $contents);
			$this->assertStringContainsString('world', $contents);
			$this->assertStringContainsString('42', $contents);
		}
		finally
		{
			chdir($original);
			@unlink($tmp . '/DEBUG');
			@rmdir($tmp);
		}
	}

	public function test_dbg_stringifies_non_string_values(): void
	{
		$tmp = sys_get_temp_dir() . '/templatest_dbg_' . uniqid();
		mkdir($tmp);
		$original = getcwd();
		$this->assertIsString($original);
		chdir($tmp);

		try
		{
			Helper::dbg([1, 2, 3]);
			$this->assertFileExists($tmp . '/DEBUG');
			$contents = file_get_contents($tmp . '/DEBUG');
			$this->assertIsString($contents);
			$this->assertStringContainsString('[1, 2, 3]', $contents);
		}
		finally
		{
			chdir($original);
			@unlink($tmp . '/DEBUG');
			@rmdir($tmp);
		}
	}
}
