<?php

declare(strict_types=1);

namespace Templatest;

/**
 * Built-in filters of the template engine.
 *
 * Every filter lives in a method named `filter_<name>`.  A method named
 * `filter_<name>_also_<alias>` is registered under both names, e.g.
 * `filter_escape_also_e` provides the `escape` and the `e` filter.
 */
class TemplatestFilters extends TemplatestEscaper
{
	/**
	 * Filters registered by the user.
	 *
	 * @var array<string, callable>
	 */
	protected array $filters = [];

	/**
	 * Filters shipped with the engine.
	 *
	 * @var array<string, callable>
	 */
	protected array $builtin_filters = [];

	/**
	 * Location of the template tag which is currently processed.
	 */
	protected ?string $loc = null;

	/**
	 * Whether the value which is currently processed must not be indented.
	 */
	protected bool $pre = false;

	public function __construct()
	{
		$this->register_builtin_filters();
	}

	/**
	 * Discover all `filter_*` methods and register them.
	 */
	private function register_builtin_filters(): void
	{
		foreach (get_class_methods(self::class) as $method)
		{
			if (!preg_match('/^filter_(.+)$/', $method, $match))
			{
				continue;
			}

			$name = $match[1];

			if (preg_match('/^(.+)_also_([^_]+)$/', $name, $alias))
			{
				$this->builtin_filters[$alias[1]] = $this->$method(...);
				$this->builtin_filters[$alias[2]] = $this->$method(...);
			}
			else
			{
				$this->builtin_filters[$name] = $this->$method(...);
			}
		}
	}

	/**
	 * Add a user filter function.
	 */
	public function filter(string $id, callable $func): void
	{
		$this->filters[$id] = $func;
	}

	/**
	 * Return the filters which have been registered by the user.
	 *
	 * Built-in filters are not included, they are available in every instance.
	 *
	 * @return array<string, callable>
	 */
	public function get_filters(): array
	{
		return $this->filters;
	}

	/**
	 * Return the filters which have been registered by the user.
	 *
	 * @return array<string, callable>
	 */
	public function get_user_filters(): array
	{
		return $this->filters;
	}

	/**
	 * Register a list of user filters.
	 *
	 * @param array<string, callable> $list
	 */
	public function set_filters(array $list): void
	{
		foreach ($list as $id => $func)
		{
			$this->filters[$id] = $func;
		}
	}

	/**
	 * Apply a filter to a value.
	 *
	 * A `null` value is passed through unchanged so that a `default` filter
	 * further down the pipe is still able to substitute it.
	 *
	 * @param string      $name  name of the filter
	 * @param mixed       $value value to filter
	 * @param list<mixed> $args  additional arguments of the filter
	 */
	public function call_filter(string $name, mixed $value, array $args = []): mixed
	{
		$func = $this->filters[$name] ?? $this->builtin_filters[$name] ?? null;

		if ($func === null)
		{
			trigger_error('unknown filter ' . $name . ' at ' . $this->loc, E_USER_WARNING);

			return $value;
		}

		array_unshift($args, $value);

		return call_user_func_array($func, $args);
	}

	/**
	 * Escape a value for the given context.
	 */
	public function filter_escape_also_e(mixed $value, string $mode = 'html'): mixed
	{
		switch ($mode)
		{
			case 'raw':
				break;

			case 'html':
				return $this->escape_html($value);

			case 'js':
				return $this->escape_js($value);

			case 'css':
				return $this->escape_css($value);

			case 'url':
				return $this->escape_url($value);

			case 'html_attr':
			case 'attr':
				return $this->escape_html_attr($value);

			default:
				trigger_error('invalid escape mode ' . $mode . ' at ' . $this->loc, E_USER_WARNING);
		}

		return $value;
	}

	/**
	 * Substitute the value when it is empty.
	 */
	public function filter_default(mixed $value, mixed $default): mixed
	{
		return ($value === null || $value === false) ? $default : $value;
	}

	/**
	 * Format a value with sprintf().
	 */
	public function filter_format(mixed $value, string $fmt): string
	{
		return sprintf($fmt, Helper::to_text($value));
	}

	/**
	 * Turn any value into a readable string.
	 */
	public function filter_stringify(mixed $value): string
	{
		return (string) Helper::stringify($value);
	}

	/**
	 * Format a unix timestamp.
	 */
	public function filter_date(mixed $value, string $fmt): string
	{
		return date($fmt, Helper::to_int($value));
	}

	/**
	 * Implode an array.
	 */
	public function filter_join(mixed $value, string $glue = ''): string
	{
		$list = [];

		foreach ((array) $value as $one)
		{
			$list[] = Helper::to_text($one);
		}

		return implode($glue, $list);
	}

	/**
	 * Lowercase a value.
	 */
	public function filter_lower(mixed $value): string
	{
		return mb_strtolower(Helper::to_text($value));
	}

	/**
	 * Uppercase a value.
	 */
	public function filter_upper(mixed $value): string
	{
		return mb_strtoupper(Helper::to_text($value));
	}

	/**
	 * Format a number.
	 */
	public function filter_number(mixed $value, int $decimals = 0, string $dec_point = ',', string $thousands_sep = '.'): string
	{
		return number_format(Helper::to_float($value), $decimals, $dec_point, $thousands_sep);
	}

	/**
	 * Discard a value.
	 */
	public function filter_void(mixed $value): null
	{
		return null;
	}

	/**
	 * Read a nested value by its dotted path.
	 */
	public function filter_index(mixed $value, string $path): mixed
	{
		if (str_starts_with($path, '.'))
		{
			$path = substr($path, 1);
		}

		foreach (explode('.', $path) as $idx)
		{
			if (is_array($value))
			{
				if (!isset($value[$idx]))
				{
					return null;
				}

				$value = $value[$idx];

				continue;
			}

			if ($value instanceof \ArrayAccess)
			{
				if (!isset($value[$idx]))
				{
					return null;
				}

				$value = $value[$idx];

				continue;
			}

			if (is_object($value))
			{
				throw new \Error('Cannot use object of type ' . $value::class . ' as array');
			}

			if (is_string($value))
			{
				if (preg_match('/^-?\d+$/', $idx) !== 1)
				{
					return null;
				}

				$offset = (int) $idx;

				if (!isset($value[$offset]))
				{
					return null;
				}

				$value = $value[$offset];

				continue;
			}

			return null;
		}

		return $value;
	}

	/**
	 * Replace pairs of search and replace strings.
	 */
	public function filter_replace(mixed $value, mixed ...$pairs): mixed
	{
		$search  = [];
		$replace = [];

		foreach (array_values($pairs) as $i => $str)
		{
			if ($i % 2)
			{
				$replace[] = Helper::to_text($str);
			}
			else
			{
				$search[] = Helper::to_text($str);
			}
		}

		return str_replace($search, $replace, Helper::to_text($value));
	}

	/**
	 * Encode a value as JSON.
	 */
	public function filter_json_encode(mixed $value, string ...$options): string|false
	{
		$flags = 0;

		foreach ($options as $option)
		{
			$option = strtoupper($option);

			if (!str_starts_with($option, 'JSON_'))
			{
				$option = 'JSON_' . $option;
			}

			if (defined($option))
			{
				$flags |= Helper::to_int(constant($option));
			}
			else
			{
				trigger_error('invalid json_encode option ' . $option . ' at ' . $this->loc, E_USER_WARNING);
			}
		}

		return json_encode($value, $flags);
	}

	/**
	 * Decode a JSON string.
	 */
	public function filter_json_decode(mixed $value): mixed
	{
		return json_decode(Helper::to_text($value), true);
	}

	/**
	 * Replace spaces with non breaking spaces.
	 */
	public function filter_sp2nbsp(mixed $value): string
	{
		return (string) preg_replace_callback(
			'# ( +)|^ #',
			function (array $match): string {
				$n = strlen($match[1] ?? '');

				return str_repeat('&nbsp; ', $n >> 1) . str_repeat('&nbsp;', $n & 1);
			},
			Helper::to_text($value)
		);
	}

	/**
	 * Remove superfluous whitespace between HTML tags.
	 */
	public function filter_spaceless(mixed $value): string
	{
		// Use a variable so PHP doesn't choke on the @xsi delimiter
		$pattern = '@' .
			'<(?<script>script).*?<\/script\s*>|' .
			'<(?<style>style).*?<\/style\s*>|' .
			'<!(?<comment>--).*?-->|' .
			'<(?<tag>[\/\w.:-]*)(?:".*?"|\'.*?\'|[^\'">]+)*>|' .
			'(?<text>((<[^!\/\w.:-])?[^<]*)+)|' .
			'@xsi';

		if (preg_match_all($pattern, Helper::to_text($value), $matches, PREG_SET_ORDER) === false)
		{
			return Helper::to_text($value);
		}

		$raw_tag = false;
		$html    = '';

		foreach ($matches as $token)
		{
			$tag = isset($token['tag']) ? strtolower($token['tag']) : null;

			$content = $token[0];
			$strip   = false;

			if ($tag === null)
			{
				if (!empty($token['style']))
				{
					$strip = true;
				}
			}
			else
			{
				if ($tag === 'pre' || $tag === 'textarea')
				{
					$raw_tag = $tag;
				}
				else if ($tag === '/pre' || $tag === '/textarea')
				{
					$raw_tag = false;
				}
				else if (!$raw_tag)
				{
					if ($tag !== '')
					{
						$content = (string) preg_replace('#\s+(/?>)#', '$1', $content);
					}
					else
					{
						if (str_ends_with($html, ' ') && ($spaces = strspn($content, " \t\r\n\x0b")) > 0)
						{
							$content = substr($content, $spaces);
						}
					}

					$strip = true;
				}
			}

			if ($strip)
			{
				$content = strtr($content, "\t\r\n\x0b", '    ');

				while (($lesser = str_replace('  ', ' ', $content)) != $content)
				{
					$content = $lesser;
				}
			}

			$html .= $content;
		}

		return $html;
	}

	/**
	 * Replace regular expression matches.
	 */
	public function filter_regex(mixed $value, string $re, string $to, int $limit = -1, bool $strict = false): ?string
	{
		$count  = 0;
		$result = @preg_replace($re, $to, Helper::to_text($value), $limit, $count);

		if ($result === null)
		{
			trigger_error('regex ' . $re . ' failed at ' . $this->loc, E_USER_WARNING);
		}
		else if ($strict && !$count)
		{
			$result = null;
		}

		return $result;
	}

	/**
	 * Trim whitespace off a value.
	 */
	public function filter_trim(mixed $value, string $character_mask = " \t\n\r\0\x0B"): string
	{
		return trim(Helper::to_text($value), $character_mask);
	}

	/**
	 * URL encode a scalar or a list of key/value pairs.
	 */
	public function filter_url_encode(mixed $value): string
	{
		if (!is_array($value))
		{
			return rawurlencode(Helper::to_text($value));
		}

		$list = [];

		foreach ($value as $id => $val)
		{
			$list[] = Helper::qencode(Helper::to_text($id), Helper::to_text($val));
		}

		return implode('&', $list);
	}

	/**
	 * Remove HTML tags.
	 */
	public function filter_striptags(mixed $value, string $allowable_tags = ''): string
	{
		return strip_tags(Helper::to_text($value), $allowable_tags);
	}

	/**
	 * Turn line breaks into paragraphs.
	 */
	public function filter_nl2br(mixed $value): string
	{
		$list = preg_split('/(?:\r\n|\r|\n){2,}/', Helper::to_text($value), -1, PREG_SPLIT_NO_EMPTY) ?: [];

		foreach ($list as &$paragraph)
		{
			$paragraph = '<p>' . str_replace("\n", "<br>\n", $paragraph) . '</p>';
		}
		unset($paragraph);

		return implode("\n\n", $list);
	}

	/**
	 * Shorten a value to the given number of characters.
	 */
	public function filter_truncate(mixed $value, int $limit, string $ellipsis = '...'): string
	{
		$text = Helper::to_text($value);

		if (mb_strlen($text) > $limit)
		{
			$split  = explode(' ', mb_substr($text, 0, $limit));
			$split1 = array_slice($split, 0, -1);
			$text   = implode(' ', $split1 ?: $split) . $ellipsis;
		}

		return $text;
	}

	/**
	 * Split a value into a list.
	 *
	 * @return list<string>
	 */
	public function filter_split(mixed $value, mixed $delimiter, int $limit = PHP_INT_MAX): array
	{
		$text = Helper::to_text($value);

		if (Helper::is_empty($delimiter))
		{
			return str_split($text, max(1, $limit));
		}

		$separator = Helper::to_text($delimiter);

		if ($separator === '')
		{
			return str_split($text, max(1, $limit));
		}

		return explode($separator, $text, $limit);
	}

	/**
	 * Pick an item out of a list by its index.
	 */
	public function filter_list(mixed $value, mixed ...$items): mixed
	{
		$index = Helper::to_int($value);

		return ($index >= 0 && $index < count($items)) ? $items[$index] : array_pop($items);
	}

	/**
	 * Write a value to the debug log and return it unchanged.
	 */
	public function filter_dbg(mixed $value): mixed
	{
		// suppress ALL errors. templatest is meant to be used standalone, and this is LONE dependency on wacko
		@Helper::dbg($this->loc, $value);

		return $value;
	}

	/**
	 * Surround a value with a prefix and a postfix.
	 */
	public function filter_enclose(mixed $value, string $pref = '', string $post = ''): string
	{
		return $pref . Helper::to_text($value) . $post;
	}

	/**
	 * Render the value attribute of a checkbox.
	 */
	public function filter_check(mixed $value, mixed $on): string
	{
		return ' value="' . Helper::to_int($on) . '" ' . ((Helper::to_int($value) == Helper::to_int($on)) ? 'checked ' : '');
	}

	/**
	 * Render the checked attribute of a checkbox.
	 */
	public function filter_checkbox(mixed $value): string
	{
		return (Helper::to_int($value)) ? ' checked ' : '';
	}

	/**
	 * Render the selected attribute of an option.
	 */
	public function filter_select(mixed $value, mixed $on): string
	{
		return ($value == $on) ? ' selected ' : '';
	}

	/**
	 * Suppress line break stripping and auto-indent.
	 */
	public function filter_pre(mixed $value): mixed
	{
		$this->pre = true;

		return $value;
	}
}
