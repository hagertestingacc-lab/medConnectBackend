<?php

namespace Tests\Feature;

use App\Models\Order;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use ReflectionMethod;
use Tests\TestCase;

class OrderCancellationConcurrencyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));

        Schema::create('orders', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('doctor_id')->nullable();
            $table->string('order_type');
            $table->string('status');
            $table->timestamps();
        });

        Schema::create('order_items', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('product_id');
            $table->unsignedInteger('quantity');
            $table->string('sub_status');
            $table->timestamps();
        });

        Schema::create('product', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('stock');
            $table->timestamps();
        });
    }

    public function test_repeated_cancellation_restocks_only_non_cancelled_items_once(): void
    {
        $stockedProductId = DB::table('product')->insertGetId([
            'stock' => 5,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $alreadyCancelledProductId = DB::table('product')->insertGetId([
            'stock' => 7,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $orderId = DB::table('orders')->insertGetId([
            'doctor_id' => null,
            'order_type' => 'sale',
            'status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('order_items')->insert([
            [
                'order_id' => $orderId,
                'product_id' => $stockedProductId,
                'quantity' => 3,
                'sub_status' => 'confirmed',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'order_id' => $orderId,
                'product_id' => $alreadyCancelledProductId,
                'quantity' => 4,
                'sub_status' => 'cancelled',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $order = Order::findOrFail($orderId);
        $cancelAndRestock = new ReflectionMethod(Order::class, 'cancelAndRestock');

        $this->assertTrue($cancelAndRestock->invoke($order, 'pending'));
        $this->assertFalse($cancelAndRestock->invoke($order, 'pending'));

        $this->assertSame(8, (int) DB::table('product')->where('id', $stockedProductId)->value('stock'));
        $this->assertSame(7, (int) DB::table('product')->where('id', $alreadyCancelledProductId)->value('stock'));
        $this->assertSame('cancelled', DB::table('orders')->where('id', $orderId)->value('status'));
    }
}
