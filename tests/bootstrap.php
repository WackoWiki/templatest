<?php

declare(strict_types=1);

/*
 * Test bootstrap.
 *
 * Loads the Composer autoloader and any required setup for the test suite.
 */

require __DIR__ . '/../vendor/autoload.php';

// Ensure tests have a known working directory context
chdir(__DIR__);

// Ensure templates directory exists (writable, used as scratch space)
$templates_dir = __DIR__ . '/Templates';
if (!is_dir($templates_dir))
{
	mkdir($templates_dir, 0777, true);
}
