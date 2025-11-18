<?php
namespace App\Repositories\Contracts;

use App\Models\Order;
use Illuminate\Database\Eloquent\Collection;

interface OrderRepositoryInterface
{
    public function create(array $data): Order;

    public function findByIdempotencyKey(string $key): ?Order;


    public function findByIdsAndPrice(array $ids, float $price, string $side): Collection;

    public function updateStatus(Order $order, string $status): bool;

}
