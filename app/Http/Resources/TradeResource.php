<?php
namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TradeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'taker_order' => new OrderResource($this->whenLoaded('takerOrder')),
            'maker_order' => new OrderResource($this->whenLoaded('makerOrder')),
            'price' => $this->price,
            'quantity' => $this->quantity,
            'created_at' => $this->created_at,
        ];
    }
}
