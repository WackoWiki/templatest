<?php

declare(strict_types=1);

namespace Templatest\Tests;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * Guard for the code style of the sources.
 *
 * The style of this code base is human oriented, it uses the keyword
 * `else if` instead of `elseif`.  php-cs-fixer does not enforce that, the
 * "elseif" rule is switched off for exactly that reason, so the style is
 * checked here.
 */
#[CoversNothing]
final class CodeStyleTest extends TestCase
{
	public function test_the_sources_use_else_if_instead_of_elseif(): void
	{
		$offenders = [];

		$directory = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator(dirname(__DIR__) . '/src', \FilesystemIterator::SKIP_DOTS)
		);

		/** @var \SplFileInfo $file */
		foreach ($directory as $file)
		{
			if (!$file->isFile() || $file->getExtension() !== 'php')
			{
				continue;
			}

			$text = (string) file_get_contents($file->getPathname());

			if (preg_match('/(?<![A-Za-z0-9_$])elseif(?![A-Za-z0-9_$])/', $text) === 1)
			{
				$offenders[] = $file->getPathname();
			}
		}

		$this->assertSame([], $offenders, 'the sources use "else if", not "elseif"');
	}
}
