<?php
declare(strict_types=1);

// A small test runner: rebuilds the test database before every test, then sends
// real Request objects through App, so routing, roles, validation and SQL all run.
// Usage: php tests/run.php [part of a test name]

require __DIR__ . '/../src/autoload.php';
require __DIR__ . '/Harness.php';

$tests = [];
function test(string $name, callable $body): void
{
    global $tests;
    $tests[$name] = $body;
}

foreach (glob(__DIR__ . '/*_test.php') as $file) {
    require $file;
}

$failed = 0;
$ran = 0;
foreach ($tests as $name => $body) {
    if (isset($argv[1]) && stripos($name, $argv[1]) === false) {
        continue;
    }
    $ran++;
    try {
        $body(new Harness());
        echo "  ok    $name\n";
    } catch (Throwable $error) {
        $failed++;
        echo "  FAIL  $name\n        {$error->getMessage()}\n        {$error->getFile()}:{$error->getLine()}\n";
    }
}
echo "\n$ran tests, $failed failed\n";
exit($failed > 0 || $ran === 0 ? 1 : 0);
