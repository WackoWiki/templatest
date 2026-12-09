<?php

declare(strict_types=1);

namespace Templatest;

use Templatest\Exception\RuntimeException;

/**
 * Public API of the template engine.
 *
 * Values are written into a template with `set()`, with the magic `__set()`
 * or by invoking the instance.  Paths are separated by underscores, e.g.
 * `$tpl->nav_item_text = 'Hello'` addresses the variable `text` of the
 * subpattern `item` of the subpattern `nav`.
 *
 * @phpstan-import-type AnySet from Templatest
 * @phpstan-import-type Pattern from Templatest
 * @phpstan-import-type Store from Templatest
 * @phpstan-import-type SubSet from Templatest
 */
class TemplatestUser extends TemplatestSetter
{
	/**
	 * Name of the pattern this instance renders.
	 */
	private string $main = '';

	/**
	 * Pull actions registered by the user.
	 *
	 * @var array<string, callable>
	 */
	private array $pulls = [];

	/**
	 * Number of instantiated patterns, keyed by their path.
	 *
	 * @var array<string, int>
	 */
	private array $sets = [];

	/**
	 * Prefix which is prepended to every name.
	 */
	private string $chroot = '';

	/**
	 * Stack of chroot prefixes.
	 *
	 * @var list<string>
	 */
	private array $stack = [];

	/**
	 * Root of the rendered tree.
	 *
	 * @var Pattern
	 */
	private array $root;

	/**
	 * @param Store  $template compiled template
	 * @param string $main     name of the pattern to render
	 *
	 * @throws RuntimeException when the pattern does not exist
	 */
	public function __construct(array $template, string $main)
	{
		$pat = $template['patterns'][$main] ?? null;

		if ($pat === null || !isset($pat['chunks']))
		{
			throw new RuntimeException('instantiating unknown pattern ' . $main . ' from file ' . $template['file']);
		}

		parent::__construct($template);

		$this->main = $main;

		if (isset($pat['static']))
		{
			$root = [
				'file'   => 0,
				'line'   => 0,
				'chunks' => [0 => implode('', $pat['chunks'])],
			];
		}
		else
		{
			$root = [
				'file'   => 0,
				'line'   => 0,
				'chunks' => [0 => ''],
				'sub'    => [
					'' => [
						[
							'place'    => 0,
							'line'     => 0,
							'block'    => '',
							'pipe'     => [],
							'pattern'  => $main,
							'instance' => null,
						],
					],
				],
			];
		}

		$this->root = $root;
	}

	/**
	 * Add a pull function.
	 *
	 * The function is called with `($is_block, $call_location, ...$args)`.
	 */
	public function pull(string $id, callable $func): void
	{
		$this->pulls[$id] = $func;
	}

	/**
	 * Clone by pattern name.
	 *
	 * @param string      $name name of the pattern to clone
	 * @param list<mixed> $args arguments of the call
	 */
	public function __call(string $name, array $args): TemplatestUser
	{
		$clone = new TemplatestUser($this->store, $name);
		$clone->pulls = $this->pulls;
		$clone->set_filters($this->get_filters());

		return $clone;
	}

	/**
	 * Render a pattern and all of its children.
	 *
	 * The pattern is rendered on a copy, so that rendering the same template
	 * twice yields the same result.
	 *
	 * @param Pattern $pat pattern to render
	 */
	private function commit(array $pat): string
	{
		if (isset($pat['pull']))
		{
			foreach ($pat['pull'] as $pull)
			{
				$loc  = ($this->store['files'][$pat['file']][0] ?? '?') . ':' . $pull['line'];
				$func = $this->pulls[$pull['id']] ?? null;

				if ($func === null || !is_callable($func))
				{
					throw new RuntimeException('using unknown pull ' . $pull['id'] . ': at ' . $loc);
				}

				// single place from where pull: handlers called
				$args = $pull['args'];
				array_unshift($args, $pull['block'] !== false, $loc);

				$this->assign($pat, $pull, call_user_func_array($func, $args));
			}
		}

		if (isset($pat['sub']))
		{
			foreach ($pat['sub'] as $subs)
			{
				foreach ($subs as $slot)
				{
					$data = $slot['instance'];

					if ($data !== null)
					{
						$this->assign($pat, $slot, $this->commit($data), $data['prefix'] ?? null);
					}
				}
			}
		}

		return implode('', $pat['chunks'] ?? []);
	}

	/**
	 * Render the template.
	 */
	public function __toString(): string
	{
		return $this->commit($this->root);
	}

	/**
	 * Set values, e.g. `$tpl('name', 'value')`.
	 */
	public function __invoke(mixed ...$args): void
	{
		$this->set(...$args);
	}

	/**
	 * Enter a context, all names are prefixed with $base afterwards.
	 *
	 * @return int depth of the context which has been left
	 */
	public function enter(string $base): int
	{
		$i = count($this->stack);
		$this->stack[] = $this->chroot;
		$this->chroot .= $base;

		return $i;
	}

	/**
	 * Leave the current context.
	 */
	public function leave(?int $to = null): void
	{
		do
		{
			$this->chroot = array_pop($this->stack) ?? '';
		}
		while ($this->stack && isset($to) && count($this->stack) > $to);
	}

	/**
	 * Return how often a path has been instantiated.
	 */
	public function __get(string $name): int
	{
		return (int) ($this->sets[$this->chroot . $name] ?? 0);
	}

	/**
	 * Set a value, e.g. `$tpl->name = 'value'`.
	 */
	public function __set(string $name, mixed $value): void
	{
		$this->set($this->chroot . $name, $value);
	}

	/**
	 * Set one or more values.
	 *
	 * - set('name', 'value') sets a single variable
	 * - set('a_b', 'value') sets a variable of a subpattern
	 * - set('a', 'b_b2', 'value') sets a variable of a nested subpattern
	 * - set(['a', 'b'], 'value') sets a variable of a subpattern
	 * - set('sub', ['var' => 'value']) sets variables of a subpattern
	 */
	public function set(mixed ...$args): void
	{
		if (!isset($this->root['sub']))
		{
			$this->report_error('nothing to set in pattern ', $this->main);

			return;
		}

		if (count($args) === 1 && is_array($args[0]))
		{
			$args = $args[0];
		}

		$n_args = count($args);

		if ($n_args === 0)
		{
			return;
		}

		$value = $args[$n_args - 1] ?? null;

		if ($value === false || $value === null)
		{
			return; // skip if value is empty
		}

		// the slot must not be copied into a local variable, the copy would keep the
		// pattern shared and force a copy of it on every write
		if (!isset($this->root['sub'][''][0]))
		{
			$this->report_error('nothing to set in pattern ', $this->main);

			return;
		}

		$err = $this->walk($this->root, $this->root['sub'][''][0], $args, '');

		if ($err !== null)
		{
			$this->report_error('template set: ', $err);
		}
	}

	/**
	 * Walk down the pattern tree and assign a value.
	 *
	 * @param Pattern              $parent pattern which contains the slot
	 * @param SubSet               $slot   slot of the pattern within its parent
	 * @param array<array-key, mixed> $args  remaining path and the value
	 * @param string               $path   path of the pattern which is addressed
	 *
	 * @return string|null error message
	 */
	private function walk(array &$parent, array &$slot, array $args, string $path): ?string
	{
		if ($slot['instance'] === null)
		{
			// instantiate pattern
			$slot['instance'] = $this->store['patterns'][$slot['pattern']];
			$this->increment_sets($path);
		}

		// the instance is worked on by reference, so that partial results
		// survive an error in one of the sibling slots
		$pat = &$slot['instance'];

		for (; ;)
		{
			$name = array_shift($args);

			if (!$args)
			{
				// path exhausted, only value remains, so we instructed to assign into sub!
				if (is_array($name))
				{
					$err = null;

					foreach ($name as $i => $value)
					{
						if (is_string($i))
						{
							$err = $this->walk($parent, $slot, [$i, $value], $path);
						}
						else
						{
							$err = $this->walk($parent, $slot, [$value], $path);
						}

						if ($err !== null)
						{
							break;
						}
					}

					return $err;
				}

				// $tpl->sub = true; -- just to instantiate subpattern
				if ($name === true)
				{
					return null;
				}

				return "`$path' do not reference variable";
			}

			if (is_array($name))
			{
				$args = array_merge($name, $args);
			}
			else if (is_string($name))
			{
				if (str_contains($name, '_'))
				{
					$args = array_merge(explode('_', $name), $args);
				}
				else if ($name !== '')
				{
					break;
				}
			}
			else
			{
				return "`$path' variable " . Helper::stringify($name) . ' must be string';
			}
		}

		$path_1 = ($path !== '' ? $path . '_' : '') . $name;

		if (isset($pat['sub'][$name]))
		{
			foreach ($pat['sub'][$name] as &$child)
			{
				$err = $this->walk($pat, $child, $args, $path_1);

				if ($err !== null)
				{
					unset($child);

					return $err;
				}
			}

			unset($child);
		}
		else if (isset($pat['var'][$name]))
		{
			if (isset($args[1]))
			{
				return "`$path_1' variable trailed by " . Helper::stringify(array_slice($args, 0, -1));
			}

			$vars = $pat['var'][$name];

			if (isset($pat['set'][$name]))
			{
				// auto-commit on repeated setting
				$this->assign($parent, $slot, $this->commit($pat), $pat['prefix'] ?? null);

				// re-instantiate pattern
				$pat = $this->store['patterns'][$slot['pattern']];
				$this->increment_sets($path);
			}

			$sets        = $pat['set'] ?? [];
			$sets[$name] = 1;
			$pat['set']  = $sets;

			foreach ($vars as $var)
			{
				$this->assign($pat, $var, $args[0]);
			}
		}
		else
		{
			return "`$path_1' variable undeclared";
		}

		return null;
	}

	/**
	 * Count the instantiation of a pattern path.
	 */
	private function increment_sets(string $var): void
	{
		$n = (int) ($this->sets[$var] ?? 0);

		if ($var !== '')
		{
			foreach ($this->sets as $s_var => $s_cnt)
			{
				if (!strncmp($var . '_', $s_var, strlen($var) + 1))
				{
					unset($this->sets[$s_var]);
				}
			}
		}
		else
		{
			$this->sets = [];
		}

		$this->sets[$var] = $n + 1;
	}
}
