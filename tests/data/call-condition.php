<?php

declare(strict_types=1);

namespace IanFlanagan\PhpstanRules\NoAssertCalls\Tests\data\CallCondition;

use Acme\Client;

final class Counter
{
    private int $n = 0;

    public function next(): int
    {
        return ++$this->n;
    }

    public function isReady(): bool
    {
        return $this->n > 0;
    }

    public static function start(): int
    {
        return 1;
    }
}

function nextId(): int
{
    return 1;
}

function assignedFromMethod(Counter $counter): void
{
    $next = $counter->next();
    assert($next > 0);
}

function methodInCondition(Counter $counter): void
{
    assert($counter->next() > 0);
}

function assignedFromStaticMethod(): void
{
    $start = Counter::start();
    assert($start > 0);
}

function functionInCondition(): void
{
    assert(nextId() > 0);
}

function assignedFromPhpFunction(string $json): void
{
    $data = json_decode($json);
    assert(is_array($data));
}

function assignedFromPackageMethod(Client $client): void
{
    $response = $client->fetch();
    assert(is_string($response));
}

function assignedEarlier(Counter $counter): void
{
    $next = $counter->next();
    echo $next;
    assert($next > 0);
}

function testsACall(Counter $counter): void
{
    assert($counter->isReady());
}

function assignedInsideABlock(Counter $counter, bool $early): void
{
    if ($early) {
        $next = $counter->next();
    } else {
        $next = 1;
    }
    assert($next > 0);
}

function assertedInsideABlock(Counter $counter, bool $early): void
{
    $next = $counter->next();
    if ($early) {
        assert($next > 0);
    }
}
