<?php
namespace App\Services;

use App\Models\Order;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Cache;

class OrderbookService
{
    private const BUY_KEY = 'orderbook:buy';
    private const SELL_KEY = 'orderbook:sell';
    private const LOCK_KEY = 'orderbook:lock';
    private const LOCK_TIMEOUT = 10;

    public function addOrder(Order $order): void
    {
        $key = $this->getKey($order->side);
        $score = $this->getScore($order);

        Redis::zadd($key, [$order->id => $score]);
    }

    public function removeOrder(Order $order): void
    {
        $key = $this->getKey($order->side);
        Redis::zrem($key, $order->id);
    }

    public function getMatchingOrderIds(string $side, string $price): array
    {
        $oppositeSide = $side === 'buy' ? 'sell' : 'buy';
        $key = $this->getKey($oppositeSide);

        if ($oppositeSide === 'buy') {
            $maxScore = -bcmul($price, '1', 8);
            $orderIds = Redis::zrangebyscore($key, '-inf', $maxScore);
        } else {
            $minScore = bcmul($price, '1', 8);
            $orderIds = Redis::zrangebyscore($key, $minScore, '+inf');
        }

        return array_map('intval', $orderIds);
    }

    public function acquireLock(string $lockId): bool
    {
        return Cache::lock(self::LOCK_KEY, self::LOCK_TIMEOUT)
            ->get();
    }

    public function releaseLock(): void
    {
        Cache::lock(self::LOCK_KEY)->forceRelease();
    }

    private function getKey(string $side): string
    {
        return $side === 'buy' ? self::BUY_KEY : self::SELL_KEY;
    }

    private function getScore(Order $order): float
    {
        $price = (float) $order->price;
        return $order->side === 'buy' ? -$price : $price;
    }

    public function clear(): void
    {
        Redis::del(self::BUY_KEY);
        Redis::del(self::SELL_KEY);
    }
}
