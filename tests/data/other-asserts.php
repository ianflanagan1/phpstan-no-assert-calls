<?php

declare(strict_types=1);

namespace IanFlanagan\PhpstanRules\NoAssertCalls\Tests\data\OtherAsserts;

function assert(bool $condition): bool
{
    return $condition;
}

final class Checker
{
    public function assert(bool $condition): bool
    {
        return $condition;
    }

    public function check(int $n): bool
    {
        return assert($n > 0) && $this->assert($n > 1);
    }
}

function firstClassCallable(): \Closure
{
    return \assert(...);
}
