<?php

declare(strict_types=1);

namespace IanFlanagan\PhpstanRules\NoAssertCalls\Tests\data\Spellings;

final class Basket
{
    private int $count = 0;

    public function check(): void
    {
        \assert($this->count > 0);
        ASSERT($this->count > 1);
    }
}
