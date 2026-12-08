<?php

declare(strict_types=1);

namespace Templatest\Tests;

/**
 * Helper which captures the warnings triggered by the code under test.
 *
 * PHPUnit 12 does not turn PHP warnings into exceptions anymore, they are
 * reported as warning events.  Tests which expect a warning therefore have
 * to install their own error handler.
 */
trait CapturesWarnings
{
	/**
	 * Run a callback and return all warnings which it triggered.
	 *
	 * @param callable(): mixed $callback code to run
	 *
	 * @return list<string> warning messages
	 */
	private function capture_warnings(callable $callback): array
	{
		$captured = [];

		set_error_handler(
			function (int $errno, string $errstr) use (&$captured): bool {
				$captured[] = $errstr;

				return true;
			}
		);

		try
		{
			$callback();
		}
		finally
		{
			restore_error_handler();
		}

		return $captured;
	}

	/**
	 * Run a callback and return the warning which it triggered, if any.
	 *
	 * @param callable(): mixed $callback code to run
	 *
	 * @return string|null warning message
	 */
	private function capture_warning(callable $callback): ?string
	{
		$captured = $this->capture_warnings($callback);

		return $captured[0] ?? null;
	}

	/**
	 * Assert that the callback triggers a warning which contains $needle.
	 *
	 * @param callable(): mixed $callback code to run
	 */
	private function assert_warning_contains(string $needle, callable $callback): void
	{
		$captured = $this->capture_warnings($callback);

		$this->assertNotEmpty($captured, 'expected a warning to be triggered');

		foreach ($captured as $warning)
		{
			if (str_contains($warning, $needle))
			{
				$this->assertStringContainsString($needle, $warning);

				return;
			}
		}

		$this->fail('no warning contains "' . $needle . '", got: ' . implode(', ', $captured));
	}

	/**
	 * Run a callback and swallow all warnings it triggers.
	 *
	 * @param callable(): mixed $callback code to run
	 */
	private function ignore_warnings(callable $callback): void
	{
		set_error_handler(static fn(int $errno, string $errstr): bool => true);

		try
		{
			$callback();
		}
		finally
		{
			restore_error_handler();
		}
	}
}
