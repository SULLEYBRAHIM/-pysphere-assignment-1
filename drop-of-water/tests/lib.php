<?php
/** A very small test harness: no download needed, runs with XAMPP's own PHP. */
declare(strict_types=1);

$GLOBALS['checks'] = $GLOBALS['failures'] = 0;

function same($expected, $actual, string $label): void
{
    $GLOBALS['checks']++;
    if ($expected !== $actual) {
        $GLOBALS['failures']++;
        echo "  FAIL  $label\n        expected " . var_export($expected, true) . "\n        got      " . var_export($actual, true) . "\n";
    }
}

/** Passes when $work is refused with a message containing $part. */
function refused(string $part, callable $work, string $label): void
{
    try {
        $work();
        same("refused: $part", 'accepted', $label);
    } catch (\App\Core\RuleException $error) {
        same(true, stripos($error->getMessage(), $part) !== false, "$label (message was: {$error->getMessage()})");
    }
}

function section(string $name): void
{
    echo "- $name\n";
}

function finish(): void
{
    echo "\n{$GLOBALS['checks']} checks, {$GLOBALS['failures']} failed\n";
    exit($GLOBALS['failures'] ? 1 : 0);
}
