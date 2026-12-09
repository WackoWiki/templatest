<?php

declare(strict_types=1);

namespace Templatest\Tests;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * Guard for the technical documentation of the engine.
 *
 * The document describes the behavior of the engine, it is easy to let it drift
 * away from the sources.  This test parses the document and checks that
 *
 * - every PHP code block is syntactically correct,
 * - every method which is called in the document exists,
 * - every public method of the engine is documented,
 * - every name of a pattern and of a variable in the document is a valid name,
 * - every entry of the table of contents has a heading.
 *
 * The test is skipped when the document is not there, e.g. in a distribution
 * which ships the sources only.
 */
#[CoversNothing]
final class DocumentationTest extends TestCase
{
	/**
	 * The document which is checked.
	 */
	private const DOCUMENT = __DIR__ . '/../docs/TEMPLATEST_DOCUMENTATION.md';

	/**
	 * The names which are not methods of the engine but the names of the
	 * patterns which are cloned through the magic `__call()` method.
	 */
	private const PATTERNS = [
		'column',
		'footer',
		'form',
		'header',
		'i18n',
		'item',
		'page',
		'pageheader',
		'productitem',
		'row',
		'simplefooter',
		'simpleheader',
		'textareafield',
		'textfield',
		'user',
	];

	/**
	 * The names which the document shows on purpose as invalid ones.
	 *
	 * They are the counterexamples of the rule that a name is alphanumeric,
	 * they have to stay in the document.
	 */
	private const INVALID_NAMES = [
		'item_text',
		'my_pattern',
	];

	/**
	 * The text of the document, empty when it is not there.
	 */
	private static string $text = '';

	public static function setUpBeforeClass(): void
	{
		self::$text = is_file(self::DOCUMENT) ? (string) file_get_contents(self::DOCUMENT) : '';
	}

	/**
	 * The document has to be there.
	 */
	public function test_the_document_exists(): void
	{
		if (!is_file(self::DOCUMENT))
		{
			$this->markTestSkipped('the documentation is not part of this installation');
		}

		$this->assertNotSame('', self::$text);
	}

	/**
	 * Every PHP code block of the document has to be syntactically correct.
	 */
	public function test_the_php_code_blocks_are_valid(): void
	{
		$problems = [];

		$tokens = 0;

		foreach (self::code_blocks() as $n => $code)
		{
			try
			{
				$tokens += count(token_get_all('<?php ' . $code, TOKEN_PARSE));
			}
			catch (\ParseError $e)
			{
				$problems[] = 'block #' . $n . ': ' . $e->getMessage() . "\n" . $code;
			}
		}

		$this->assertSame([], $problems, 'every PHP code block of the document parses');
		$this->assertGreaterThan(0, $tokens, 'the document holds PHP code');
	}

	/**
	 * Every method which is called in the document has to exist.
	 */
	public function test_the_documented_methods_exist(): void
	{
		$problems = [];

		foreach (self::calls() as $call)
		{
			if (in_array($call, self::PATTERNS, true))
			{
				// a pattern which is cloned through the magic __call() method
				continue;
			}

			if (!self::has_method($call))
			{
				$problems[] = $call;
			}
		}

		$this->assertSame([], $problems, 'every method which is called in the document exists');
	}

	/**
	 * Every public method of the engine has to be documented.
	 */
	public function test_every_public_method_is_documented(): void
	{
		$problems = [];

		foreach (self::classes() as $class)
		{
			$reflection = new \ReflectionClass($class);

			foreach ($reflection->getMethods(\ReflectionMethod::IS_PUBLIC) as $method)
			{
				if ($method->getDeclaringClass()->getName() !== $reflection->getName())
				{
					// the method is inherited
					continue;
				}

				if ($method->getName() === '__construct')
				{
					continue;
				}

				$name = $method->getName();

				if ($class === \Templatest\TemplatestFilters::class && str_starts_with($name, 'filter_'))
				{
					// a built-in filter is documented under the name of the filter
					$filter = substr($name, 7);

					if (str_contains($filter, '_also_'))
					{
						[$filter, $alias] = explode('_also_', $filter, 2);

						if (!self::mentions($filter) && !self::mentions($alias))
						{
							$problems[] = $class . '::' . $name;
						}

						continue;
					}

					if (!self::mentions($filter))
					{
						$problems[] = $class . '::' . $name;
					}

					continue;
				}

				if (!self::mentions($name))
				{
					$problems[] = $class . '::' . $name;
				}
			}
		}

		$this->assertSame([], $problems, 'every public method of the engine is documented');
	}

	/**
	 * Every name of a pattern and of a variable in the document has to be valid.
	 */
	public function test_the_documented_names_are_valid(): void
	{
		$problems = [];

		foreach (self::names() as $name)
		{
			if (in_array($name, self::INVALID_NAMES, true))
			{
				// the document shows this name on purpose as an invalid one
				continue;
			}

			if (preg_match('/^[a-z][a-z\d]*$/i', $name) !== 1)
			{
				$problems[] = $name;
			}
		}

		$this->assertSame([], $problems, 'every name of the document is alphanumeric');
	}

	/**
	 * The counterexamples of the name rule have to stay in the document.
	 */
	public function test_the_invalid_names_are_still_documented(): void
	{
		foreach (self::INVALID_NAMES as $name)
		{
			$this->assertStringContainsString($name, self::$text);
		}
	}

	/**
	 * Every entry of the table of contents has to have a heading.
	 */
	public function test_the_table_of_contents_is_complete(): void
	{
		$problems = [];

		foreach (self::toc() as $anchor)
		{
			if (!in_array($anchor, self::anchors(), true))
			{
				$problems[] = $anchor;
			}
		}

		$this->assertSame([], $problems, 'every entry of the table of contents has a heading');
	}

	/**
	 * The classes of the engine which form the public API.
	 *
	 * @return list<class-string>
	 */
	private static function classes(): array
	{
		return [
			\Templatest\Templatest::class,
			\Templatest\TemplatestUser::class,
			\Templatest\TemplatestSetter::class,
			\Templatest\TemplatestFilters::class,
			\Templatest\TemplatestEscaper::class,
			\Templatest\Helper::class,
		];
	}

	/**
	 * Whether one of the classes of the engine has a public method of that name.
	 *
	 * @param string $name the name of the method
	 */
	private static function has_method(string $name): bool
	{
		foreach (self::classes() as $class)
		{
			if (method_exists($class, $name))
			{
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether the document mentions a name.
	 *
	 * @param string $name the name to look for
	 */
	private static function mentions(string $name): bool
	{
		return (bool) preg_match('/(?<![a-z\d_])' . preg_quote($name, '/') . '(?![a-z\d_])/i', self::$text);
	}

	/**
	 * The PHP code blocks of the document.
	 *
	 * @return array<int, string>
	 */
	private static function code_blocks(): array
	{
		$blocks = [];

		if (preg_match_all('/^```php\h*$\n(.*?)^```\h*$/ms', self::$text, $matches, PREG_SET_ORDER))
		{
			foreach ($matches as $match)
			{
				$blocks[] = $match[1];
			}
		}

		return $blocks;
	}

	/**
	 * The method calls of the document.
	 *
	 * @return list<string>
	 */
	private static function calls(): array
	{
		$calls = [];

		if (preg_match_all('/(?:\$[a-z_][a-z\d_]*|Templatest)(?:->|::)([a-z_][a-z\d_]*)\s*\(/i', self::$text, $matches))
		{
			foreach ($matches[1] as $call)
			{
				$calls[] = $call;
			}
		}

		return array_values(array_unique($calls));
	}

	/**
	 * The names of the patterns and of the variables of the document.
	 *
	 * @return list<string>
	 */
	private static function names(): array
	{
		$names = [];

		// the definitions of the patterns
		if (preg_match_all('/\[\h*=+\h*([a-z][a-z\d_]*)\h*=+\h*\]/i', self::$text, $matches))
		{
			foreach ($matches[1] as $name)
			{
				$names[] = $name;
			}
		}

		// the variables of the tags
		if (preg_match_all("/\[\h*'+([^']+)'+\h*\]/", self::$text, $matches))
		{
			foreach ($matches[1] as $content)
			{
				$content = trim($content);

				if ($content === '' || $content[0] === '#')
				{
					continue;
				}

				$first = strtok($content, " \t\n\r");

				if ($first === false)
				{
					continue;
				}

				// a pull action, a path, a filter argument
				if (str_ends_with($first, ':') || str_contains($first, '.') || str_contains($first, '_'))
				{
					continue;
				}

				$names[] = $first;
			}
		}

		return array_values(array_unique($names));
	}

	/**
	 * The anchors of the table of contents.
	 *
	 * @return list<string>
	 */
	private static function toc(): array
	{
		$anchors = [];

		if (preg_match_all('/\]\(#([a-z0-9\-]+)\)/', self::$text, $matches))
		{
			foreach ($matches[1] as $anchor)
			{
				$anchors[] = $anchor;
			}
		}

		return array_values(array_unique($anchors));
	}

	/**
	 * The anchors of the headings of the document.
	 *
	 * @return list<string>
	 */
	private static function anchors(): array
	{
		$anchors = [];

		if (preg_match_all('/^#{1,6}\h+(.+)$/m', self::$text, $matches))
		{
			foreach ($matches[1] as $heading)
			{
				$title = strtolower(trim($heading));
				$title = (string) preg_replace('/[`*_]/', '', $title);
				$title = (string) preg_replace('/[^a-z0-9\- ]/', '', $title);
				$title = str_replace(' ', '-', $title);

				$anchors[] = $title;
			}
		}

		return $anchors;
	}
}
