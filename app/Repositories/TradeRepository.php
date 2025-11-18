<?php
namespace App\Repositories;

use App\Models\Trade;
use App\Repositories\Contracts\TradeRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;

class TradeRepository implements TradeRepositoryInterface
{
    public function create(array $data): Trade
    {
        return Trade::create($data);
    }

    public function createMany(array $trades): Collection
    {
        $created = new Collection();
        foreach ($trades as $trade) {
            $created->push($this->create($trade));
        }
        return $created;
    }

    public function getByTakerOrderId(int $orderId): Collection
    {
        return Trade::where('taker_order_id', $orderId)
            ->with(['takerOrder', 'makerOrder'])
            ->get();
    }
}
