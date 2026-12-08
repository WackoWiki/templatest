<?php

declare(strict_types=1);

namespace Templatest;

use Templatest\Exception\RuntimeException;

/**
 * Push-style (with pull methods for e.g. csrf & i18n) lazy topo-ordered
 * incremental building liberated from von Neumann style applicative
 * transition template engine for WackoWiki.
 *
 * Template syntax
 * ---------------
 *
 * A pattern is introduced by a line like `[ === main === ]`.  The number of
 * equal signs is free.  A pattern is *not* terminated, it ends where the next
 * pattern begins or at the end of the file.
 *
 * Inside a pattern a tag is a bracketed, quoted string:
 *
 *	[ ' content ' ]
 *
 * The number of quotes in front of and behind the content has to be the same,
 * but it does not select the kind of the tag.  The content decides:
 *
 * - `name`       a variable, `name` must be alphanumeric and start with a
 *                letter
 * - `prefix:`    a pull action without arguments
 * - `prefix: a`  a pull action with arguments
 * - `pattern`    a reference to another pattern, if a pattern of that name
 *                exists
 *
 * The content may be followed by a filter pipe:
 *
 *	[ ' name | upper | default "anonymous" ' ]
 *
 * A subpattern can be defined inline:
 *
 *	[= item _ =
 *		<li>[ ' text ' ]</li>
 *	=]
 *
 * The trailing underscore makes the definition anonymous, it is then only
 * reachable through the name which is given to it.  A definition without the
 * underscore is reachable by its own name.
 *
 * Before the first pattern a file may contain setup directives:
 *
 *	.escape html
 *	.escape html <pattern>
 *	.patch <pattern> <variable> <value>
 *	.include <file>
 *
 * @phpstan-type Pipe list<string>
 * @phpstan-type PipeList list<Pipe>
 * @phpstan-type VarSet array{place: int, line: int, block: string|false, pipe: PipeList}
 * @phpstan-type SubSet array{place: int, line: int, block: string|false, pipe: PipeList, pattern: string, instance: Pattern|null}
 * @phpstan-type PullSet array{place: int, line: int, block: string|false, pipe: PipeList, id: string, args: list<string>}
 * @phpstan-type AnySet VarSet|SubSet|PullSet
 * @phpstan-type TextLine array{line: int, text: string}
 * @phpstan-type Pattern array{
 *     file: int,
 *     line: int,
 *     chunks: array<int, string>,
 *     prefix?: int,
 *     static?: int,
 *     var?: array<string, list<VarSet>>,
 *     sub?: array<string, array<int, SubSet>>,
 *     pull?: list<PullSet>,
 *     escape?: string,
 *     sets?: array<int, int>,
 *     set?: array<string, int>
 * }
 * @phpstan-type Patterns array<string, Pattern>
 * @phpstan-type DraftPattern array{file: int, line: int, text: list<TextLine>}
 * @phpstan-type DraftPatterns array<string, DraftPattern>
 * @phpstan-type SetupEscape array{kind: 'escape', loc: string, mode: string, pattern: string|null}
 * @phpstan-type SetupPatch array{kind: 'patch', loc: string, pattern: string, var: string, value: string}
 * @phpstan-type Setup list<SetupEscape|SetupPatch>
 * @phpstan-type FileTime array{0: string, 1: int}
 * @phpstan-type Draft array{main: string, setup: Setup, patterns: DraftPatterns}
 * @phpstan-type Store array{
 *     main: string,
 *     file: string,
 *     files: list<FileTime>,
 *     version: int,
 *     setup: Setup,
 *     patterns: Patterns
 * }
 */
class Templatest
{
	/**
	 * Bumped whenever the compiled layout changes so that stale cache files
	 * are not mistaken for usable ones.
	 */
	public const CODE_VERSION = 9;

	/**
	 * Per file mode for cache files.
	 */
	private const CACHE_FILE_MODE = 0640;

	/**
	 * Maximum depth of nested `.include` directives.
	 */
	private const MAX_INCLUDE_LEVEL = 4;

	/**
	 * Pattern delimiter, e.g. `[ ==== main ==== ]`.
	 */
	private const PATTERN_OPEN_RE = '/^\h*\[\h*=+\h*([a-z][a-z\d]*)\h*=+\h*\]\h*$/i';

	/**
	 * Inline subpattern definition, e.g. `[= item _ =`.
	 */
	private const SUBPATTERN_OPEN_RE = '/^(\h*)\[\h*=+\h*([a-z][a-z\d]*)(\h+(_|[a-z][a-z\d]*))?\b(.*?)\h*=+\h*$/i';

	/**
	 * Inline subpattern terminator, e.g. `=]`.
	 */
	private const SUBPATTERN_CLOSE_RE = '/^\h*=+\h*\]\h*$/i';

	/**
	 * @var array<string, Store>
	 */
	private static array $store = [];

	/**
	 * @var list<FileTime>
	 */
	private static array $file_times = [];

	private static int $file_count = 0;

	/**
	 * @var array<string, int>
	 */
	private static array $file_idx = [];

	/**
	 * @var list<string>
	 */
	private static array $error = [];

	private static ?TemplatestSetter $setter = null;

	/**
	 * Reset all static state. Intended for test isolation only.
	 * Call this between tests if your tests share the same Templatest class.
	 */
	public static function reset_state(): void
	{
		self::$store      = [];
		self::$file_times = [];
		self::$file_count = 0;
		self::$file_idx   = [];
		self::$error      = [];
		self::$setter     = null;
	}

	/**
	 * Compile (or load from cache) a template and return a renderable instance.
	 *
	 * @param string      $filename  template file to read
	 * @param string|null $cache_dir optional directory for compiled cache files
	 */
	public static function read(string $filename, ?string $cache_dir = null): TemplatestUser
	{
		$cache = &self::$store[$filename];

		if (!isset($cache))
		{
			$cache_file = null;

			if ($cache_dir !== null)
			{
				$cache_file = Helper::join_path($cache_dir, strtr($filename, '/', '@'));

				if ($cache_file === false)
				{
					$cache_file = null;
				}
				else
				{
					clearstatcache();

					// read cache file only if w-bits set - 'turn cache off' feature
					if ((@fileperms($cache_file) & 0222)
						&& ($text = file_get_contents($cache_file))
						&& ($decoded = Helper::unserialize_data($text))
						// a cache file which was written by another version of
						// the engine uses another layout, it is discarded
						// silently and rewritten with the current one below
						&& self::is_usable_store($decoded)
					) {
						$cache = $decoded;

						foreach ($cache['files'] as $one)
						{
							[$fname, $ftime] = $one;

							if (!($mtime = @filemtime($fname)) || $mtime != $ftime)
							{
								$cache = null;
								break;
							}
						}
					}
				}
			}

			if (!isset($cache))
			{
				self::$file_count = 0;
				self::$file_idx   = [];
				self::$file_times = [];
				self::$error      = [];

				$draft = self::parse_file($filename);

				$patterns = $draft['patterns'];

				self::inline_definitions($patterns);

				$compiled = [];

				foreach ($patterns as $name => $one)
				{
					$compiled[$name] = self::compile($one, $patterns);
				}

				$store = [
					'main'     => $draft['main'],
					'file'     => $filename,
					'files'    => self::$file_times,
					'version'  => self::CODE_VERSION,
					'setup'    => $draft['setup'],
					'patterns' => $compiled,
				];

				if (!self::has_errors() && $store['main'] === '')
				{
					self::$error[] = 'no main template found';
				}

				if (self::has_errors())
				{
					self::aband(implode(', ', self::$error) . ' in ' . $filename);
				}

				self::$setter = new TemplatestSetter($store);

				// TODO set encoding

				// patches & default encodings
				foreach ($store['setup'] as $one)
				{
					switch ($one['kind'])
					{
						case 'escape':
							foreach ($store['patterns'] as $name => &$pat)
							{
								if (isset($pat['escape']) ? $name === $one['pattern'] : !$one['pattern'])
								{
									$pat['escape'] = $one['mode'];
								}
							}
							unset($pat);
							break;

						case 'patch':
							self::$setter->patch($one['pattern'], $one['var'], $one['value'], $one['loc']);
							break;
					}
				}

				$store['setup'] = [];

				self::inline_static_subs($store);
				self::inline_defaults($store);

				// cache to file
				// we won't write cache if w-bits is off, per-file 'turn cache off' feature
				if ($cache_file !== null
					&& (!@file_exists($cache_file) || (@fileperms($cache_file) & 0222))
				) {
					file_put_contents($cache_file, Helper::serialize_data($store));
					chmod($cache_file, self::CACHE_FILE_MODE);
				}

				// cache to factory
				$cache = $store;
			}
		}

		return new TemplatestUser($cache, $cache['main']);
	}

	/**
	 * Report whether a problem was found while parsing the template.
	 */
	private static function has_errors(): bool
	{
		return self::$error !== [];
	}

	/**
	 * Check whether the content of a cache file can be used as a compiled store.
	 *
	 * A cache file which was written by another version of the engine uses a
	 * different layout.  Such a file is discarded silently, the template is
	 * compiled again and the cache file is rewritten with the current layout.
	 *
	 * @phpstan-assert-if-true Store $decoded
	 */
	private static function is_usable_store(mixed $decoded): bool
	{
		if (!is_array($decoded) || ($decoded['version'] ?? null) !== self::CODE_VERSION)
		{
			return false;
		}

		$main = $decoded['main'] ?? null;

		if (!is_string($main) || $main === '')
		{
			return false;
		}

		$patterns = $decoded['patterns'] ?? null;

		if (!is_array($patterns) || !isset($patterns[$main]))
		{
			return false;
		}

		$files = $decoded['files'] ?? null;

		if (!is_array($files))
		{
			return false;
		}

		foreach ($files as $one)
		{
			if (!is_array($one) || !is_string($one[0] ?? null) || !is_int($one[1] ?? null))
			{
				return false;
			}
		}

		return true;
	}

	/**
	 * Parse a template file into patterns and setup directives.
	 *
	 * @return Draft
	 */
	private static function parse_file(string $file, int $level = 0): array
	{
		/** @var Draft $store */
		$store = [
			'main'     => '',
			'setup'    => [],
			'patterns' => [],
		];

		if ($level > self::MAX_INCLUDE_LEVEL)
		{
			self::$error[] = 'too deep template inclusion';

			return $store;
		}

		if (!(@is_file($file) && @is_readable($file)))
		{
			self::$error[] = 'template file ' . $file . ' not found';

			return $store;
		}

		if (isset(self::$file_idx[$file]))
		{
			$file_idx = self::$file_idx[$file];
		}
		else
		{
			$file_idx = self::$file_idx[$file] = self::$file_count++;
			self::$file_times[$file_idx] = [$file, (int) filemtime($file)];
		}

		$part = '';
		$text = [];

		$lines = file($file);

		if ($lines === false)
		{
			self::$error[] = 'cannot read template file ' . $file;

			return $store;
		}
		foreach ($lines as $line_no => $line)
		{
			if (preg_match('@^\h*\[\h*=+\h*(?://|#).*=+\h*\]\h*$@i', $line))
			{
				// [ ==== // some text === ] comment
				continue;
			}

			if (preg_match(self::PATTERN_OPEN_RE, $line, $match))
			{
				if ($part !== '')
				{
					$store['patterns'][$part]['text'] = $text;
				}

				$part = $match[1];
				$text = [];

				if ($store['main'] === '' && $level === 0)
				{
					$store['main'] = $part; // save first ("main") pattern name
				}

				$store['patterns'][$part] = [
					'file' => $file_idx,
					'line' => $line_no + 1,
					'text' => [],
				];

				continue;
			}

			if ($part !== '')
			{
				$line = self::sanitize($line);

				if (!str_ends_with($line, "\n"))
				{
					$line .= "\n";
				}

				$text[] = [
					'line' => $line_no + 1,
					'text' => $line,
				];

				continue;
			}

			// setup directives are only allowed outside of patterns
			$act = self::split_tag($line, false);
			$n   = count($act);

			switch ((string) ($act[0] ?? ''))
			{
				case '.escape':
					if ($n == 2 || $n == 3)
					{
						$store['setup'][] = [
							'kind'    => 'escape',
							'loc'     => $file . ':' . ($line_no + 1),
							'mode'    => $act[1],
							'pattern' => $act[2] ?? null,
						];
					}
					break;

				case '.patch':
					if ($n == 4)
					{
						$store['setup'][] = [
							'kind'    => 'patch',
							'loc'     => $file . ':' . ($line_no + 1),
							'pattern' => $act[1],
							'var'     => $act[2],
							'value'   => $act[3],
						];
					}
					break;

				case '.include':
					if ($n == 2)
					{
						$included = self::parse_file(
							Helper::join_path(dirname($file), $act[1]) ?: '',
							$level + 1
						);

						$store['setup']    = array_merge($store['setup'], $included['setup']);
						$store['patterns'] = array_merge($store['patterns'], $included['patterns']);
					}
					break;
			}
		}

		// flush the last pattern, it may have been terminated implicitly
		if ($part !== '')
		{
			$store['patterns'][$part]['text'] = $text;
		}

		return $store;
	}

	/**
	 * Hoist inline subpattern definitions into standalone patterns.
	 *
	 * @param DraftPatterns $patterns patterns of the parsed template
	 */
	private static function inline_definitions(array &$patterns): void
	{
		// [ ==== abc def ==
		//   ....
		// ===== ]
		while (!isset($stable))
		{
			$stable = true;

			/** @var array{i: int, line: int, recall: string, name: string}|null $pending */
			$pending = null;

			foreach ($patterns as &$meta)
			{
				foreach ($meta['text'] as $i => &$num_line)
				{
					$line_no = $num_line['line'];
					$line    = $num_line['text'];

					if (preg_match(self::SUBPATTERN_OPEN_RE, $line, $match))
					{
						if (($pat_name = $match[4]) !== '')
						{
							if (ctype_punct($pat_name))
							{
								// name anonymous one-off pattern to be unique in global space
								$pat_name = pathinfo(self::$file_times[$meta['file']][0], PATHINFO_FILENAME)
									. ':' . $line_no;
							}

							$recall = $match[2] . ' ';
						}
						else
						{
							$pat_name = $match[2];
							$recall   = '';
						}

						$recall = "{$match[1]}[ '''''' {$recall}{$pat_name}{$match[5]} '''''' ]\n";

						if (isset($patterns[$pat_name]))
						{
							self::$error[] = 'attempt of redefining pattern ' . $pat_name
								. ' at ' . self::$file_times[$meta['file']][0] . ':' . $line_no;
						}
						else
						{
							$pending = [
								'i'      => $i,
								'line'   => $line_no,
								'recall' => $recall,
								'name'   => $pat_name,
							];
						}
					}
					else if (preg_match(self::SUBPATTERN_CLOSE_RE, $line) && $pending !== null)
					{
						// cut off old [= ... =] block, and replace it with lone recall line
						$cut = array_splice($meta['text'], $pending['i'], $i + 1 - $pending['i'], [[
							'line' => $pending['line'],
							'text' => $pending['recall'],
						]]);

						// define new pattern, it will be globally recallable from now on
						$patterns[$pending['name']] = [
							'file' => $meta['file'],
							'line' => $pending['line'],
							'text' => array_slice($cut, 1, -1),
						];

						$pending = null;
						unset($stable);
						break 2; // force full rescan - compilation phase not meant to be optimal ;)
					}
				}
				unset($num_line);
			}
			unset($meta);
		}
	}

	/**
	 * Turn the text of a pattern into a list of chunks.
	 *
	 * @param DraftPattern  $draft    pattern to compile
	 * @param DraftPatterns $patterns all known patterns
	 *
	 * @return Pattern compiled pattern
	 */
	private static function compile(array $draft, array $patterns): array
	{
		$text     = '';
		$eol_pos  = 0;
		$line_pos = [];

		foreach ($draft['text'] as $num_line)
		{
			$text .= $num_line['text'];
			$line_pos[$num_line['line']] = ($eol_pos += strlen($num_line['text']));
		}

		// the trailing newlines are not part of the pattern
		$text = rtrim($text, "\n");

		$meta = [
			'file'   => $draft['file'],
			'line'   => $draft['line'],
			'prefix' => self::compute_prefix($text),
			'chunks' => [],
		];

		$chunks   = [];
		$static   = 1;
		$offset   = 0;
		$chunk    = 0; // sorry php, we need to track index instead of using [] appendage

		// if no matches - page is static
		if (preg_match_all('/\[\h*(\'+)(.+?)(\'+)\h*\]/s', $text, $matches, PREG_OFFSET_CAPTURE | PREG_SET_ORDER))
		{
			foreach ($matches as $m)
			{
				// skip tags with unequal amount of lead/trail quotes
				if (strlen($m[1][0]) !== strlen($m[3][0]))
				{
					continue;
				}

				// offset before and after tag
				$until = $m[0][1];
				$next  = $m[0][1] + strlen($m[0][0]);

				// span horizontal spaces around ['...'] tag to find out block or inline usage
				for ($beg = $until; $beg > $offset && ($text[$beg - 1] === ' ' || $text[$beg - 1] === "\t"); --$beg);
				for ($end = $next; isset($text[$end]) && ($text[$end] === ' ' || $text[$end] === "\t"); ++$end);

				if ((!$beg || $text[$beg - 1] === "\n") && (!isset($text[$end]) || $text[$end] === "\n"))
				{
					// block usage - single tag on line with possible whitespace prefix
					$block = substr($text, $beg, $until - $beg);
					$until = $beg;
					$next  = $end + 1;
				}
				else
				{
					// inline usage
					$block = false;
				}

				// save static text chunk if not empty
				if ($offset < $until)
				{
					$chunks[$chunk++] = substr($text, $offset, $until - $offset);
				}

				$offset = $next;

				$tag  = trim($m[2][0]);
				$pipe = self::split_tag($tag);

				// skip comments and empty tags
				if (!$pipe || !$pipe[0])
				{
					continue;
				}

				// emit placeholder for var/sub/pull patch-ins
				$chunks[$placement = $chunk++] = '';

				// find out line number of tag for diags
				$line_no = 0;

				foreach ($line_pos as $no => $offs)
				{
					if ($until < $offs)
					{
						$line_no = $no;

						break;
					}

					$line_no = $no;
				}

				$loc = self::$file_times[$meta['file']][0] . ':' . $line_no;

				$arg   = (array) array_shift($pipe);
				$arg_0 = (string) $arg[0];
				$n_arg = count($arg);

				// sugar: var.idx  became  var | .idx
				if ($n_arg == 1 && ($i = strpos($arg_0, '.')) > 0)
				{
					array_unshift($pipe, [substr($arg_0, $i)]);
					$arg_0 = substr($arg_0, 0, $i);
				}

				$static = 0;

				if (preg_match('/^(\w+):$/', $arg_0, $match))
				{
					// pull action: name
					$meta['pull'][] = [
						'place' => $placement,
						'line'  => $line_no,
						'block' => $block,
						'pipe'  => $pipe,
						'id'    => $match[1],
						'args'  => array_values(array_slice($arg, 1)),
					];
				}
				else if (($n_arg == 1 && isset($patterns[$arg_0]))
					|| ($n_arg == 2 && isset($patterns[$arg[1]]))
				) {
					// pattern call, named or not
					$name = $arg_0;
					$pat  = $arg[$n_arg - 1];

					if (isset($meta['var'][$name]))
					{
						self::$error[] = 'cannot redefine variable ' . $name . ' at ' . $loc;
					}

					$meta['sub'][$name][] = [
						'place'    => $placement,
						'line'     => $line_no,
						'block'    => $block,
						'pipe'     => $pipe,
						'pattern'  => $pat,
						'instance' => null,
					];
				}
				else if ($n_arg == 1 && $arg_0 && ctype_alnum($arg_0) && ctype_alpha($arg_0[0]))
				{
					// variable
					if (isset($meta['sub'][$arg_0]))
					{
						self::$error[] = 'cannot redefine subpattern ' . $arg_0 . ' at ' . $loc;
					}

					$meta['var'][$arg_0][] = [
						'place' => $placement,
						'line'  => $line_no,
						'block' => $block,
						'pipe'  => $pipe,
					];
				}
				else
				{
					self::$error[] = 'invalid tag \'' . $tag . '\' at ' . $loc;
				}
			}
		}

		// plain text tail
		if ($offset < strlen($text))
		{
			$chunks[$chunk] = substr($text, $offset);
		}

		$meta['chunks'] = $chunks;
		$static && $meta['static'] = 1;

		return $meta;
	}

	/**
	 * Inline static subpatterns into their parents.
	 *
	 * @param Store $store compiled template
	 */
	private static function inline_static_subs(array &$store): void
	{
		// inline static subpatterns
		while (!isset($stable))
		{
			$stable = 0;

			foreach ($store['patterns'] as &$pat)
			{
				if (!isset($pat['sub']))
				{
					continue;
				}

				foreach ($pat['sub'] as $subname => &$sublist)
				{
					foreach ($sublist as $i => &$sub)
					{
						$incl = $store['patterns'][$sub['pattern']];

						if (isset($incl['static']))
						{
							self::$setter?->assign($pat, $sub, implode('', $incl['chunks'] ?? []), $incl['prefix'] ?? null, 1);

							unset($sublist[$i]);

							if (!$sublist)
							{
								unset($pat['sub'][$subname]);

								if (!$pat['sub'])
								{
									unset($pat['sub']);

									if (empty($pat['var']) && empty($pat['pull']))
									{
										$pat['static'] = 2;
									}
								}
							}

							unset($stable);
						}
					}
					unset($sub);
				}
				unset($sublist);
			}
			unset($pat);
		}
	}

	/**
	 * Pre-fill chunks with the default values of their filters.
	 *
	 * @param Store $store compiled template
	 */
	private static function inline_defaults(array &$store): void
	{
		foreach ($store['patterns'] as &$pat)
		{
			foreach (['sub', 'var'] as $what)
			{
				if (!isset($pat[$what]))
				{
					continue;
				}

				foreach ($pat[$what] as $sublist)
				{
					foreach ($sublist as $sub)
					{
						foreach ($sub['pipe'] as $act)
						{
							if (count($act) == 2 && $act[0] === 'default')
							{
								// 2 is to not set if already patched in
								self::$setter?->assign($pat, $sub, $act[1], null, 2);
							}
						}
					}
				}
			}
		}
		unset($pat);
	}

	/**
	 * Find the largest common whitespace prefix of non-empty lines in pattern, for auto-indent.
	 * NB also used by TemplatestSetter class.
	 */
	public static function compute_prefix(string $text): int
	{
		$result = 0;
		$len    = strlen($text);
		$base   = null;

		for ($i = 0; $i < $len; $i = $eol + 1)
		{
			$eol = strpos($text, "\n", $i);

			if ($eol === false)
			{
				$eol = $len;
			}

			// we have no interest in empty or all-whitespace lines
			if ($i + ($ws = strspn($text, " \t", $i)) < $eol)
			{
				$prefix = substr($text, $i, $ws);

				if ($base === null)
				{
					$base = $prefix;

					if (($result = $ws) == 0)
					{
						break;
					}
				}
				// bithack to find index of first differing char in two strings
				else if (($diff = strspn($base ^ $prefix, "\0")) < $result)
				{
					if (($result = $diff) == 0)
					{
						break;
					}
				}
			}
		}

		return $result;
	}

	/**
	 * Split tag - var | join ", " | raw | - into arg pipe list.
	 *
	 * @return ($piping is true ? list<list<string>> : list<string>)
	 */
	private static function split_tag(string $tag, bool $piping = true): array
	{
		$raw = preg_match_all('/"(?:\\\\.|[^\\\\"])*"|\'(?:\\\\.|[^\\\\\'])*\'|\||[^\s\|\'"]+/', $tag, $matches)
			? $matches[0]
			: [];

		$split = [];

		foreach ($raw as $i => $one)
		{
			if ($one[0] == '#' || !strncmp($one, '//', 2))
			{
				// comment - everything before it is the tag
				break;
			}
			else if ($one[0] == '"')
			{
				$one = stripcslashes(substr($one, 1, -1));
			}
			else if ($one[0] == "'")
			{
				$one = str_replace(['\\\\', '\\\''], ['\\', '\''], substr($one, 1, -1));
			}

			$split[] = $one;
		}

		if (!$piping)
		{
			return $split;
		}

		$start = 0;
		$n     = count($split);
		$args  = [];

		for ($i = 0; $i < $n; ++$i)
		{
			if ($split[$i] === '|')
			{
				$args[] = array_slice($split, $start, $i - $start);
				$start  = $i + 1;
			}
		}

		$args[] = array_slice($split, $start, $n - $start);

		return $args;
	}

	/**
	 * We live in the world without \r \v \0 -- they are stripped off on arrival
	 * from files of from user data.
	 */
	public static function sanitize(string $line): string
	{
		return str_replace(["\r", "\x0b", "\0"], '', $line);
	}

	/**
	 * Report a fatal template problem.
	 *
	 * @throws RuntimeException
	 */
	private static function aband(string $str): void
	{
		throw new RuntimeException('templatest: ' . $str);
	}
}
