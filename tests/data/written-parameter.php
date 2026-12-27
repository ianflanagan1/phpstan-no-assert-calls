<?php

declare(strict_types=1);

namespace IanFlanagan\PhpstanRules\NoAssertCalls\Tests\data\WrittenParameter;

function assigned(int $n): void
{
    $n = $n * 2;
    echo 'x';
    assert($n > 0);
}

function compoundAssigned(int $n): void
{
    $n += 1;
    echo 'x';
    assert($n > 0);
}

function incremented(int $n): void
{
    $n++;
    assert($n > 0);
}

function takenByReference(int $n): void
{
    $alias = &$n;
    $alias = -1;
    assert($n > 0);
}

function passedToACall(array $items): void
{
    sort($items);
    assert($items !== []);
}

function usedByReference(int $n): void
{
    $set = function () use (&$n): void {
        $n = -1;
    };
    $set();
    assert($n > 0);
}

/**
 * @param list<int> $ns
 */
function foreachTarget(int $n, array $ns): void
{
    foreach ($ns as $n) {
        echo $n;
    }
    assert($n > 0);
}

function listTarget(int $n): void
{
    [$n] = [-1];
    assert($n > 0);
}

function unsetFirst(?int $n): void
{
    if ($n === null) {
        unset($n);
        return;
    }
    assert($n > 0);
}

function extracted(int $n, array $values): void
{
    extract($values);
    assert($n > 0);
}

function writtenInTheCondition(int $n): void
{
    assert(($n -= 1) > 0);
}

function writtenAfter(int $n): void
{
    assert($n > 0);
    $n = 0;
    echo $n;
}

function caught(int $n): void
{
    try {
        echo 'x';
    } catch (\Exception $n) {
        echo 'y';
    }
    assert($n > 0);
}

function writtenByAVariableName(int $n, string $name): void
{
    $$name = -1;
    assert($n > 0);
}
