<?php

declare(strict_types=1);

namespace Templatest;

/**
 * Writes values into the chunks of a compiled pattern.
 *
 * @phpstan-import-type AnySet from Templatest
 * @phpstan-import-type Pattern from Templatest
 * @phpstan-import-type Store from Templatest
 */
class TemplatestSetter extends TemplatestFilters
{
	/**
	 * Default escaper.
	 */
	public const ESCAPER = 'raw';

	/**
	 * Compiled template.
	 *
	 * @var Store
	 */
	protected array $store;

	/**
	 * Whether the tag which is currently processed is used as a block.
	 */
	protected bool $block = false;

	/**
	 * @param Store $store compiled template
	 */
	public function __construct(array &$store)
	{
		$this->store = &$store;
		parent::__construct();
	}

	/**
	 * Write a value into the chunk which belongs to the given tag.
	 *
	 * @param Pattern  $tpl     pattern which receives the value
	 * @param AnySet   $sub     tag the value belongs to
	 * @param mixed    $text    value to write
	 * @param int|null $prefix0 known indentation of the pattern
	 * @param int|bool $static  1 = do not mark as set, 2 = default value
	 */
	public function assign(array &$tpl, array $sub, mixed $text, ?int $prefix0 = null, int|bool $static = false): void
	{
		if ($text === false || $text === null)
		{
			return;
		}

		$processed = $this->process($tpl, $sub, $text, $prefix0);

		if ($processed === null)
		{
			return;
		}

		$place = $sub['place'];

		if (isset($prefix0) && isset($tpl['sets'][$place]))
		{
			// precomputed prefix is known for patterns only. so append, for auto-commit
			// the chunk is appended in place, so that the string is not copied over and over
			if (isset($tpl['chunks'][$place]))
			{
				$tpl['chunks'][$place] .= $processed;
			}
			else
			{
				$tpl['chunks'][$place] = $processed;
			}
		}
		else if ($static !== 2 || !isset($tpl['chunks'][$place]) || $tpl['chunks'][$place] === '')
		{
			// vars & pulls
			$tpl['chunks'][$place] = $processed;
		}

		if (!$static)
		{
			$sets       = $tpl['sets'] ?? [];
			$sets[$place] = 1;
			$tpl['sets'] = $sets;
		}
	}

	/**
	 * Process a value the same way `assign()` does, but return it instead of
	 * writing it into the chunks of the pattern.
	 *
	 * @param Pattern  $tpl     pattern which receives the value
	 * @param AnySet   $sub     tag the value belongs to
	 * @param mixed    $text    value to process
	 * @param int|null $prefix0 known indentation of the pattern
	 *
	 * @return string|null processed value or null when the value is skipped
	 */
	public function render(array $tpl, array $sub, mixed $text, ?int $prefix0 = null): ?string
	{
		if ($text === false || $text === null)
		{
			return null;
		}

		return $this->process($tpl, $sub, $text, $prefix0);
	}

	/**
	 * Run a value through the filter pipe and the indentation rules.
	 *
	 * @param Pattern  $tpl     pattern which receives the value
	 * @param AnySet   $sub     tag the value belongs to
	 * @param mixed    $text    value to process
	 * @param int|null $prefix0 known indentation of the pattern
	 *
	 * @return string|null processed value or null when the value is skipped
	 */
	private function process(array &$tpl, array $sub, mixed $text, ?int $prefix0 = null): ?string
	{
		$place = $sub['place'];
		$line  = $sub['line'];
		$block = $sub['block'];
		$pipe  = $sub['pipe'];

		// set for
		$this->loc   = ($this->store['files'][$tpl['file']][0] ?? '?') . ':' . $line;
		$this->block = ($block !== false);

		$filter = -1;

		foreach ($pipe as $act)
		{
			$filter = array_shift($act) ?: '';

			if (str_contains($filter, '.'))
			{
				// sugar: "foo.bar" means "take the index bar of the current value"
				array_unshift($act, $filter);
				$filter = 'index';
			}
			else if (!$filter || $filter === 'raw')
			{
				$filter = 'escape';
				array_unshift($act, 'raw');
			}

			$text = $this->call_filter($filter, $text, $act);

			if ($text === false || $text === null)
			{
				return null;
			}
		}

		if ($text === false || $text === null)
		{
			return null;
		}

		// check if the value can be converted to string
		if (is_object($text))
		{
			if (method_exists($text, '__toString'))
			{
				$text = (string) $text;
			}
			else
			{
				$text = Helper::to_text(Helper::stringify($text));
				$this->report_error('value expected to be string, not ', $text);
			}
		}
		else if (is_array($text))
		{
			$text = Helper::to_text(Helper::stringify($text));
			$this->report_error('value expected to be string, not ', $text);
		}
		else
		{
			$text = Helper::to_text($text);
		}

		// if last filter is not escape and we setting data (not subpattern) - do default escaping
		$mode = ($tpl['escape'] ?? '') ?: self::ESCAPER;

		if ($filter !== 'escape' && $filter !== 'e' && !isset($prefix0) && $mode !== 'raw')
		{
			$text = Helper::to_text($this->call_filter('escape', $text, [$mode]));
		}

		// remove \0 \r \v
		$text = Templatest::sanitize($text);

		if ($this->block && !$this->pre)
		{
			// auto-indenting..
			$prefix = ($prefix0 !== null && $prefix0 > 0) ? $prefix0 : Templatest::compute_prefix($text);

			if ($prefix || $block)
			{
				$lines = explode("\n", $text);

				foreach ($lines as &$one_line)
				{
					// all-whitespace lines are converted to empty lines
					if (($ws = strspn($one_line, " \t")) >= strlen($one_line))
					{
						$one_line = '';
					}
					else if (!$prefix || !$ws)
					{
						$one_line = $block . $one_line;
					}
					else if ($ws <= $prefix)
					{
						// protect non-whitespace prefix - this CAN happen for precomputed prefixes
						$one_line = $block . substr($one_line, $ws);
					}
					else
					{
						$one_line = $block . substr($one_line, $prefix);
					}
				}
				unset($one_line);

				$text = implode("\n", $lines);
			}

			if ($text && !str_ends_with($text, "\n"))
			{
				$text .= "\n";
			}
		}
		else
		{
			// skip for pre and texarea
			if ($this->pre)
			{
				// remove indenting
				$text = trim($text, "\t");
			}
			else
			{
				// when doing inline substitution - all of \n is removed from the subject
				$text = trim($text, "\n");

				// all whitespace spans with \n in them replaced by single space
				for ($i = 0; ($nl = strpos($text, "\n", $i)) !== false; $i = $pre)
				{
					for ($pre = $nl; $pre > 0 && ctype_space($text[$pre - 1]); --$pre);
					$post = $nl + strspn($text, " \t\n", $nl);
					$text = substr_replace($text, ' ', $pre, $post - $pre);
				}
			}
		}

		return $text;
	}

	/**
	 * Set a variable of a pattern to a fixed value.
	 */
	public function patch(string $pat_name, string $var_name, string $value, string $loc): void
	{
		if (!isset($this->store['patterns'][$pat_name]['chunks']))
		{
			trigger_error('unknown pattern ' . $pat_name . ' at ' . $loc, E_USER_WARNING);

			return;
		}

		if (!isset($this->store['patterns'][$pat_name]['var'][$var_name]))
		{
			trigger_error('unknown variable ' . $var_name . ' at ' . $loc, E_USER_WARNING);

			return;
		}

		$pat = $this->store['patterns'][$pat_name];

		foreach ($pat['var'][$var_name] as $var)
		{
			$this->assign($pat, $var, $value, null, 1);
		}

		$this->store['patterns'][$pat_name] = $pat;
	}

	/**
	 * Report a problem to the user.
	 */
	protected function report_error(string ...$parts): void
	{
		trigger_error(implode('', $parts) . ' at ' . Helper::callee('Templatest*'), E_USER_WARNING);
	}
}
