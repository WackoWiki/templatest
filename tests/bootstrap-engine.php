<?php

declare(strict_types=1);

/*
 * Bootstrap which runs the test suite against another checkout of the engine.
 *
 * usage: TEMPLATEST_ENGINE_SRC=/path/to/src phpunit --bootstrap tests/bootstrap-engine.php
 */

$src = getenv('TEMPLATEST_ENGINE_SRC') ?: '';

if ($src === '' || !is_dir($src))
{
	fwrite(STDERR, "TEMPLATEST_ENGINE_SRC does not point to a source directory.\n");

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

require __DIR__ . '/bootstrap.php';
