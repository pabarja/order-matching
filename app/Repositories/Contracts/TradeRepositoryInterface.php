<?php
namespace App\Repositories\Contracts;

use App\Models\Trade;
use Illuminate\Database\Eloquent\Collection;

interface TradeRepositoryInterface
{
    public function create(array $data): Trade;

    public function createMany(array $trades): Collection;

    public function getByTakerOrderId(int $orderId): Collection;
}
