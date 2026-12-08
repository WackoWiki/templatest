<?php

declare(strict_types=1);

/*
 * Bootstrap which loads the *original* engine instead of the modernized one.
 *
 * It is used to prove that the test suite encodes the behaviour of the
 * original library and not the behaviour of the rewrite.
 *
 * The original engine is the committed state of this repository, it is
 * extracted from the git history.  A checkout of the upstream repository can
 * be used instead, its "src" directory is then picked up:
 *
 *     TEMPLATEST_UPSTREAM_SRC=/path/to/templatest/src \
 *         vendor/bin/phpunit --bootstrap tests/bootstrap-upstream.php
 *
 * usage: phpunit --bootstrap tests/bootstrap-upstream.php
 */

define('TEMPLATEST_UPSTREAM', true);

/**
 * Extract the original engine from the git history of this repository.
 *
 * @return string|null the directory with the sources, null on failure
 */
function templatest_extract_upstream_sources(): ?string
{
	if (!function_exists('exec'))
	{
		return null;
	}

	$root = dirname(__DIR__);
	$tmp = sys_get_temp_dir() . '/templatest_upstream_' . getmypid();

	if (!is_dir($tmp) && !mkdir($tmp, 0777, true) && !is_dir($tmp))
	{
		return null;
	}

	$command = 'git -C ' . escapeshellarg($root) . ' archive HEAD src'
		. ' | tar -x -C ' . escapeshellarg($tmp);

	$output = [];
	$status = 0;

	exec($command, $output, $status);

	if ($status !== 0 || !is_dir($tmp . '/src'))
	{
		return null;
	}

	return $tmp . '/src';
}

$src = getenv('TEMPLATEST_UPSTREAM_SRC') ?: '';

if ($src === '' || !is_dir($src))
{
	$src = templatest_extract_upstream_sources() ?? '';
}

if ($src === '')
{
	fwrite(STDERR, "The upstream sources are not available.\n"
		. "Clone https://github.com/wackowiki/templatest and point TEMPLATEST_UPSTREAM_SRC to its src directory.\n");

	exit(1);
}

spl_autoload_register(static function (string $class) use ($src): void {
	if (str_starts_with($class, 'Templatest\\'))
	{
		$rel  = str_replace('\\', '/', substr($class, strlen('Templatest\\')));
		$file = $src . '/' . $rel . '.php';

		if (is_file($file))
		{
			require $file;
		}
	}
}, true, true);

chdir(__DIR__);

$templates_dir = __DIR__ . '/Templates';
if (!is_dir($templates_dir))
{
	mkdir($templates_dir, 0777, true);
}
