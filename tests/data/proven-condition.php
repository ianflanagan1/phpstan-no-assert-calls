<?php

declare(strict_types=1);

namespace IanFlanagan\PhpstanRules\NoAssertCalls\Tests\data\ProvenCondition;

/**
 * @param positive-int $n
 */
function half(int $n): int
{
    assert($n > 0);

    return intdiv($n, 2);
}
