<?php

declare(strict_types=1);

namespace IanFlanagan\PhpstanRules\NoAssertCalls\Tests\data\ParameterCondition;

final readonly class Order
{
    public function __construct(public int $quantity)
    {
    }
}

function half(int $n): int
{
    assert($n > 0);

    return intdiv($n, 2);
}

final readonly class Orders
{
    public function first(object $order): Order
    {
        assert($order instanceof Order);

        return $order;
    }

    public function quantity(Order $order): int
    {
        assert($order->quantity > 0);

        return $order->quantity;
    }
}

function total(): \Closure
{
    return static function (?Order $order): int {
        assert($order !== null);

        return $order->quantity;
    };
}
