<?php

namespace App\Services;

use App\Repositories\Contracts\OrderRepositoryInterface;
use Illuminate\Support\Str;

class OrderService
{
    public function __construct(
        private OrderRepositoryInterface $orderRepository,
        private OrderMatchingService     $matchingService,
        private OrderbookService         $orderbookService
    )
    {
    }

    public function createOrder(array $data): array
    {
        if (!isset($data['idempotency_key'])) {
            $data['idempotency_key'] = Str::uuid()->toString();
        }

        // Check for duplicate using idempotency key
        $existingOrder = $this->orderRepository->findByIdempotencyKey($data['idempotency_key']);

        if ($existingOrder) {
            // Return existing order and its trades
            $trades = $existingOrder->takerTrades()
                ->with(['takerOrder', 'makerOrder'])
                ->get();

            return [
                'order' => $existingOrder,
                'trades' => $trades,
            ];
        }

        // Acquire distributed lock to prevent race conditions
        $lockAcquired = $this->orderbookService->acquireLock(Str::uuid()->toString());

        if (!$lockAcquired) {
            throw new \Exception('Unable to acquire lock for order processing');
        }

        try {
            // Create the order
            $order = $this->orderRepository->create($data);

            // Process matching
            $trades = $this->matchingService->processOrder($order);

            $order->refresh();

            $trades->load(['takerOrder', 'makerOrder']);

            return [
                'order' => $order,
                'trades' => $trades,
            ];

        } finally {
            $this->orderbookService->releaseLock();
        }
    }
}
