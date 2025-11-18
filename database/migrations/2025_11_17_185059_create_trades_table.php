<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('trades', function (Blueprint $table) {
            $table->id();
            $table->foreignId('taker_order_id')->constrained('orders')->onDelete('cascade');
            $table->foreignId('maker_order_id')->constrained('orders')->onDelete('cascade');
            $table->decimal('price', 20, 8);
            $table->decimal('quantity', 20, 8);
            $table->timestamps();

            $table->index('taker_order_id');
            $table->index('maker_order_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('trades');
    }
};
