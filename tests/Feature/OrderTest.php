<?php

use App\Models\Order;
use App\Models\Trade;
use Illuminate\Support\Facades\Redis;
use function Pest\Laravel\postJson;

beforeEach(function () {
    Redis::flushall();
});

test('can create a buy order', function () {
    $response = postJson(route('order.store'), [
        'side' => 'buy',
        'price' => '100.50',
        'quantity' => '10',
    ]);

    $response->assertStatus(201)
        ->assertJsonStructure([
            'order' => ['id', 'side', 'price', 'quantity', 'status'],
            'trades',
        ]);

    expect(Order::count())->toBe(1);
    expect(Order::first()->side)->toBe('buy');
    expect(Order::first()->status)->toBe('pending');
});

test('can create a sell order', function () {
    $response = postJson(route('order.store'), [
        'side' => 'sell',
        'price' => '100.50',
        'quantity' => '10',
    ]);

    $response->assertStatus(201);

    expect(Order::count())->toBe(1);
    expect(Order::first()->side)->toBe('sell');
});

test('validates required fields', function () {
    $response = postJson(route('order.store'), []);

    $response->assertStatus(422)
        ->assertJsonValidationErrors(['side', 'price', 'quantity']);
});

test('validates side must be buy or sell', function () {
    $response = postJson(route('order.store'), [
        'side' => 'invalid',
        'price' => '100',
        'quantity' => '10',
    ]);

    $response->assertStatus(422)
        ->assertJsonValidationErrors(['side']);
});

test('prevents duplicate orders with same idempotency key', function () {
    $data = [
        'idempotency_key' => 'test-key-123',
        'side' => 'buy',
        'price' => '100',
        'quantity' => '10',
    ];

    $response1 = postJson(route('order.store'), $data);
    $response2 = postJson(route('order.store'), $data);

    $response1->assertStatus(201);
    $response2->assertStatus(201);

    expect(Order::count())->toBe(1);

    $order1 = $response1->json('order.id');
    $order2 = $response2->json('order.id');
    expect($order1)->toBe($order2);
});

test('generates idempotency key if not provided', function () {
    $response = postJson(route('order.store'), [
        'side' => 'buy',
        'price' => '100',
        'quantity' => '10',
    ]);

    $response->assertStatus(201);

    $order = Order::first();
    expect($order->idempotency_key)->not->toBeNull();
});

test('matches buy and sell orders with exact same price and quantity', function () {
    // Create sell order first
    postJson(route('order.store'), [
        'side' => 'sell',
        'price' => '100',
        'quantity' => '10',
    ]);

    // Create matching buy order
    $response = postJson(route('order.store'), [
        'side' => 'buy',
        'price' => '100',
        'quantity' => '10',
    ]);

    $response->assertStatus(201);

    $data = $response->json();
    expect($data['trades'])->toHaveCount(1);
    expect($data['order']['status'])->toBe('filled');

    // Both orders should be filled
    expect(Order::where('status', 'filled')->count())->toBe(2);
});

test('matches multiple sell orders to fill one buy order', function () {
    // Create two sell orders
    postJson(route('order.store'), [
        'side' => 'sell',
        'price' => '100',
        'quantity' => '20',
    ]);

    postJson(route('order.store'), [
        'side' => 'sell',
        'price' => '100',
        'quantity' => '80',
    ]);

    // Create buy order that matches both
    $response = postJson(route('order.store'), [
        'side' => 'buy',
        'price' => '100',
        'quantity' => '100',
    ]);

    $response->assertStatus(201);

    $data = $response->json();
    expect($data['trades'])->toHaveCount(2);
    expect($data['order']['status'])->toBe('filled');

    // All three orders should be filled
    expect(Order::where('status', 'filled')->count())->toBe(3);
    expect(Trade::count())->toBe(2);
});

test('matches multiple buy orders to fill one sell order', function () {
    // Create two buy orders
    postJson(route('order.store'), [
        'side' => 'buy',
        'price' => '100',
        'quantity' => '30',
    ]);

    postJson(route('order.store'), [
        'side' => 'buy',
        'price' => '100',
        'quantity' => '70',
    ]);

    // Create sell order that matches both
    $response = postJson(route('order.store'), [
        'side' => 'sell',
        'price' => '100',
        'quantity' => '100',
    ]);

    $response->assertStatus(201);

    $data = $response->json();
    expect($data['trades'])->toHaveCount(2);
    expect($data['order']['status'])->toBe('filled');

    expect(Order::where('status', 'filled')->count())->toBe(3);
});

test('does not match if no exact quantity match available', function () {
    // Create sell order with quantity 15
    postJson(route('order.store'), [
        'side' => 'sell',
        'price' => '100',
        'quantity' => '15',
    ]);

    // Create buy order with quantity 10 (cannot be exactly matched)
    $response = postJson(route('order.store'), [
        'side' => 'buy',
        'price' => '100',
        'quantity' => '10',
    ]);

    $response->assertStatus(201);

    $data = $response->json();
    expect($data['trades'])->toHaveCount(0);
    expect($data['order']['status'])->toBe('pending');

    // Both orders should remain pending
    expect(Order::where('status', 'pending')->count())->toBe(2);
});

test('does not match if price does not match', function () {
    // Create sell order at price 100
    postJson(route('order.store'), [
        'side' => 'sell',
        'price' => '100',
        'quantity' => '10',
    ]);

    // Create buy order at price 95 (lower than sell price)
    $response = postJson(route('order.store'), [
        'side' => 'buy',
        'price' => '95',
        'quantity' => '10',
    ]);

    $response->assertStatus(201);

    $data = $response->json();
    expect($data['trades'])->toHaveCount(0);
    expect($data['order']['status'])->toBe('pending');
});

test('buy order matches sell orders at or below its price', function () {
    // Create sell order at lower price
    postJson(route('order.store'), [
        'side' => 'sell',
        'price' => '95',
        'quantity' => '10',
    ]);

    // Create buy order at higher price
    $response = postJson(route('order.store'), [
        'side' => 'buy',
        'price' => '100',
        'quantity' => '10',
    ]);

    $response->assertStatus(201);

    $data = $response->json();
    expect($data['trades'])->toHaveCount(0);
    expect($data['order']['status'])->toBe('pending');
});

test('sell order matches buy orders at or above its price', function () {
    // Create buy order at higher price
    postJson(route('order.store'), [
        'side' => 'buy',
        'price' => '105',
        'quantity' => '10',
    ]);

    // Create sell order at lower price
    $response = postJson(route('order.store'), [
        'side' => 'sell',
        'price' => '100',
        'quantity' => '10',
    ]);

    $response->assertStatus(201);

    $data = $response->json();
    expect($data['trades'])->toHaveCount(0);
    expect($data['order']['status'])->toBe('pending');
});

test('does not buy orderbook is sorted by highest price first', function () {
    // Create buy orders with different prices
    postJson(route('order.store'), ['side' => 'buy', 'price' => '100', 'quantity' => '10']);
    postJson(route('order.store'), ['side' => 'buy', 'price' => '105', 'quantity' => '10']);
    postJson(route('order.store'), ['side' => 'buy', 'price' => '95', 'quantity' => '10']);
    postJson(route('order.store'), ['side' => 'buy', 'price' => '95', 'quantity' => '10']);
    postJson(route('order.store'), ['side' => 'buy', 'price' => '95', 'quantity' => '10']);
    postJson(route('order.store'), ['side' => 'buy', 'price' => '95', 'quantity' => '10']);

    // Create sell order that can match all
    $response = postJson(route('order.store'), [
        'side' => 'sell',
        'price' => '95.00000000',
        'quantity' => '10',
    ]);

    // Should match with highest price buy order (95)
    $data = $response->json();

    expect($data['trades'])->toHaveCount(1);
    expect($data['trades'][0]['maker_order']['price'])->toBe('95.00000000');
});

test('does not sell orderbook is sorted by lowest price first', function () {
    // Create sell orders with different prices
    postJson(route('order.store'), ['side' => 'sell', 'price' => '100', 'quantity' => '10']);
    postJson(route('order.store'), ['side' => 'sell', 'price' => '95', 'quantity' => '10']);
    postJson(route('order.store'), ['side' => 'sell', 'price' => '105', 'quantity' => '10']);

    // Create buy order that can match all
    $response = postJson(route('order.store'), [
        'side' => 'buy',
        'price' => '105',
        'quantity' => '10',
    ]);

    // Should match with lowest price sell order (105)
    $data = $response->json();
    expect($data['trades'])->toHaveCount(1);
    expect($data['trades'][0]['maker_order']['price'])->toBe('105.00000000');
});

test('matches with combination of orders when exact sum is found', function () {
    // Create sell orders
    postJson(route('order.store'), ['side' => 'sell', 'price' => '100', 'quantity' => '5']);
    postJson(route('order.store'), ['side' => 'sell', 'price' => '100', 'quantity' => '15']);
    postJson(route('order.store'), ['side' => 'sell', 'price' => '100', 'quantity' => '30']);

    // Create buy order for exactly 20 (5 + 15)
    $response = postJson(route('order.store'), [
        'side' => 'buy',
        'price' => '100',
        'quantity' => '20',
    ]);

    $data = $response->json();
    expect($data['trades'])->toHaveCount(2);
    expect($data['order']['status'])->toBe('filled');

    $totalQuantity = array_reduce($data['trades'], function ($sum, $trade) {
        return bcadd($sum, $trade['quantity'], 8);
    }, '0');

    expect($totalQuantity)->toBe('20.00000000');
});

test('handles decimal quantities correctly', function () {
    postJson(route('order.store'), [
        'side' => 'sell',
        'price' => '100.5',
        'quantity' => '10.25',
    ]);

    $response = postJson(route('order.store'), [
        'side' => 'buy',
        'price' => '100.5',
        'quantity' => '10.25',
    ]);

    $data = $response->json();
    expect($data['trades'])->toHaveCount(1);
    expect($data['order']['status'])->toBe('filled');
});

test('returns trades with complete order information', function () {
    postJson(route('order.store'), [
        'side' => 'sell',
        'price' => '100',
        'quantity' => '10',
    ]);

    $response = postJson(route('order.store'), [
        'side' => 'buy',
        'price' => '100',
        'quantity' => '10',
    ]);

    $data = $response->json();

    expect($data['trades'][0])->toHaveKeys([
        'id',
        'taker_order',
        'maker_order',
        'price',
        'quantity',
        'created_at'
    ]);

    expect($data['trades'][0]['taker_order'])->toHaveKeys([
        'id', 'side', 'price', 'quantity', 'status'
    ]);

    expect($data['trades'][0]['maker_order'])->toHaveKeys([
        'id', 'side', 'price', 'quantity', 'status'
    ]);
});

test('order status changes from pending to filled after match', function () {
    $sellResponse = postJson(route('order.store'), [
        'side' => 'sell',
        'price' => '100',
        'quantity' => '10',
    ]);

    $sellOrderId = $sellResponse->json('order.id');

    postJson(route('order.store'), [
        'side' => 'buy',
        'price' => '100',
        'quantity' => '10',
    ]);

    $order = Order::find($sellOrderId);
    expect($order->status)->toBe('filled');
});

test('complex scenario with multiple orders and combinations', function () {
    // Create multiple sell orders
    postJson(route('order.store'), ['side' => 'sell', 'price' => '100', 'quantity' => '5']);
    postJson(route('order.store'), ['side' => 'sell', 'price' => '100', 'quantity' => '10']);
    postJson(route('order.store'), ['side' => 'sell', 'price' => '100', 'quantity' => '15']);
    postJson(route('order.store'), ['side' => 'sell', 'price' => '100', 'quantity' => '20']);

    // Buy order for 25 (5 + 20 or 10 + 15)
    $response = postJson(route('order.store'), [
        'side' => 'buy',
        'price' => '100',
        'quantity' => '25',
    ]);

    $data = $response->json();
    expect($data['order']['status'])->toBe('filled');
    expect($data['trades'])->toHaveCount(2);
});

test('does not create partial trades', function () {
    // Create sell order with quantity 15
    postJson(route('order.store'), [
        'side' => 'sell',
        'price' => '100',
        'quantity' => '15',
    ]);

    // Try to buy 20 (more than available)
    $response = postJson(route('order.store'), [
        'side' => 'buy',
        'price' => '100',
        'quantity' => '20',
    ]);

    $data = $response->json();
    expect($data['trades'])->toHaveCount(0);
    expect($data['order']['status'])->toBe('pending');

    // Original sell order should still be pending
    expect(Order::where('status', 'pending')->count())->toBe(2);
    expect(Order::where('status', 'filled')->count())->toBe(0);
});
