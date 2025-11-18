<?php
namespace App\Repositories;

use App\Models\Order;
use App\Repositories\Contracts\OrderRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;

class OrderRepository implements OrderRepositoryInterface
{
    public function create(array $data): Order
    {
        return Order::create($data);
    }

    public function findByIdempotencyKey(string $key): ?Order
    {
        return Order::where('idempotency_key', $key)->first();
    }


    public function findByIdsAndPrice(array $ids, float $price, $oppositeSide): Collection
    {
        return Order::whereIn('id', $ids)
            ->where('status', 'pending')
            ->where('price', $price)
            ->where('side', $oppositeSide)
            ->lockForUpdate()
            ->get();
    }

    public function updateStatus(Order $order, string $status): bool
    {
        return $order->update(['status' => $status]);
    }

}
