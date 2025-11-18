<?php

namespace App\Services;

use App\Models\Order;
use App\Repositories\Contracts\OrderRepositoryInterface;
use App\Repositories\Contracts\TradeRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class OrderMatchingService
{
    public function __construct(
        private OrderRepositoryInterface  $orderRepository,
        private TradeRepositoryInterface  $orderFillRepository,
        private OrderbookService $orderbookService
    )
    {
    }

    public function processOrder(Order $takerOrder): Collection
    {
        return DB::transaction(function () use ($takerOrder) {
            // Get potential matching order IDs from Redis
            $matchingOrderIds = $this->orderbookService->getMatchingOrderIds(
                $takerOrder->side,
                $takerOrder->price
            );

            $oppositeSide = $takerOrder->side === 'buy' ? 'sell' : 'buy';


            if (empty($matchingOrderIds)) {
                // No potential matches, add to orderbook
                $this->orderbookService->addOrder($takerOrder);
                return new Collection();
            }

            // Lock and get orders from database
            $makerOrders = $this->orderRepository->findByIdsAndPrice($matchingOrderIds, $takerOrder->price, $oppositeSide);

            if ($makerOrders->isEmpty()) {
                // No valid pending orders found
                $this->orderbookService->addOrder($takerOrder);
                return new Collection();
            }

            // Find exact quantity combination
            $combination = $this->findExactCombination(
                $makerOrders,
                $takerOrder->quantity
            );

            if (empty($combination)) {
                // No exact match found, add to orderbook
                $this->orderbookService->addOrder($takerOrder);
                return new Collection();
            }

            // Execute the match
            return $this->executeFills($takerOrder, $combination);
        });
    }

    private function findExactCombination(Collection $orders, string $targetQuantity): array
    {
        $target = bcmul($targetQuantity, '1', 8);

        // Prepare items with standardized quantities
        $items = $orders->map(function ($order) {
            return [
                'id' => $order->id,
                'order' => $order,
                'quantity' => bcmul($order->quantity, '1', 8)
            ];
        })->values()->all();

        // Dynamic programming: track all possible sums
        $states = [['sum' => '0.00000000', 'items' => []]];

        foreach ($items as $item) {
            $newStates = [];

            foreach ($states as $state) {
                $newSum = bcadd($state['sum'], $item['quantity'], 8);

                // Only keep combinations that don't exceed target
                if (bccomp($newSum, $target, 8) <= 0) {
                    $newState = [
                        'sum' => $newSum,
                        'items' => array_merge($state['items'], [$item])
                    ];

                    // Found exact match - return immediately
                    if (bccomp($newSum, $target, 8) === 0) {
                        return $newState['items'];
                    }

                    $newStates[] = $newState;
                }
            }

            $states = array_merge($states, $newStates);
        }

        return [];
    }
    private function executeFills(Order $takerOrder, array $combination): Collection
    {
        $fills = [];

        foreach ($combination as $item) {
            $makerOrder = $item['order'];

            // Create fill record
            $fills[] = [
                'taker_order_id' => $takerOrder->id,
                'maker_order_id' => $makerOrder->id,
                'price' => $makerOrder->price,
                'quantity' => $makerOrder->quantity,
            ];

            // Update maker order status
            $this->orderRepository->updateStatus($makerOrder, 'filled');

            // Remove from orderbook
            $this->orderbookService->removeOrder($makerOrder);
        }

        // Update taker order status
        $this->orderRepository->updateStatus($takerOrder, 'filled');

        // Create all fills
        return $this->orderFillRepository->createMany($fills);
    }
}
