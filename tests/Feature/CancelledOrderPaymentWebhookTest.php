<?php

namespace Tests\Feature;

use App\Models\Order;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CancelledOrderPaymentWebhookTest extends TestCase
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
            $table->string('invoice_key')->nullable();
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

        Schema::create('extend_rents', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('item_id');
            $table->string('invoice_key')->nullable();
            $table->string('status')->nullable();
            $table->timestamps();
        });

        Schema::create('product', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('stock');
            $table->timestamps();
        });
    }

    public function test_paid_callback_does_not_reopen_cancelled_order_or_change_stock(): void
    {
        $productId = DB::table('product')->insertGetId([
            'stock' => 12,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $orderId = DB::table('orders')->insertGetId([
            'doctor_id' => null,
            'order_type' => 'sale',
            'status' => 'cancelled',
            'invoice_key' => 'gateway-invoice-123',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('order_items')->insert([
            'order_id' => $orderId,
            'product_id' => $productId,
            'quantity' => 2,
            'sub_status' => 'cancelled',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->postJson('/api/webhook_json', [
            'invoice_key' => 'gateway-invoice-123',
            'invoice_status' => 'paid',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.id', $orderId)
            ->assertJsonPath('data.status', 'cancelled');

        $this->assertSame(12, (int) DB::table('product')->where('id', $productId)->value('stock'));
        $this->assertSame('cancelled', DB::table('orders')->where('id', $orderId)->value('status'));
    }

    public function test_pending_order_expiry_uses_configured_minutes(): void
    {
        config(['orders.pending_expiry_minutes' => 120]);
        $now = now();

        $expiredOrderId = DB::table('orders')->insertGetId([
            'doctor_id' => null,
            'order_type' => 'sale',
            'status' => 'pending',
            'invoice_key' => null,
            'created_at' => $now->copy()->subMinutes(120),
            'updated_at' => $now,
        ]);
        DB::table('orders')->insert([
            'doctor_id' => null,
            'order_type' => 'sale',
            'status' => 'pending',
            'invoice_key' => null,
            'created_at' => $now->copy()->subMinutes(119),
            'updated_at' => $now,
        ]);

        $this->assertSame([$expiredOrderId], Order::expiredPending()->pluck('id')->all());
    }

    public function test_failed_callback_cancels_pending_order_and_restores_stock_only_once(): void
    {
        $productId = DB::table('product')->insertGetId([
            'stock' => 5,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $orderId = DB::table('orders')->insertGetId([
            'doctor_id' => null,
            'order_type' => 'sale',
            'status' => 'pending',
            'invoice_key' => 'gateway-invoice-failed',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('order_items')->insert([
            'order_id' => $orderId,
            'product_id' => $productId,
            'quantity' => 3,
            'sub_status' => 'confirmed',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $callback = [
            'invoice_key' => 'gateway-invoice-failed',
            'invoice_status' => 'failed',
        ];

        $this->postJson('/api/webhook_json', $callback)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'cancelled');

        $this->assertSame(8, (int) DB::table('product')->where('id', $productId)->value('stock'));
        $this->assertSame('cancelled', DB::table('orders')->where('id', $orderId)->value('status'));
        $this->assertSame(
            'cancelled',
            DB::table('order_items')->where('order_id', $orderId)->value('sub_status')
        );

        $stateAfterFirstCallback = [
            DB::table('product')->where('id', $productId)->first(),
            DB::table('orders')->where('id', $orderId)->first(),
            DB::table('order_items')->where('order_id', $orderId)->first(),
        ];

        $this->postJson('/api/webhook_json', $callback)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'cancelled');

        $this->assertEquals($stateAfterFirstCallback, [
            DB::table('product')->where('id', $productId)->first(),
            DB::table('orders')->where('id', $orderId)->first(),
            DB::table('order_items')->where('order_id', $orderId)->first(),
        ]);
    }

    public function test_failed_callback_does_not_change_paid_order_or_stock(): void
    {
        $productId = DB::table('product')->insertGetId([
            'stock' => 8,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $orderId = DB::table('orders')->insertGetId([
            'doctor_id' => null,
            'order_type' => 'sale',
            'status' => 'paid',
            'invoice_key' => 'gateway-invoice-paid',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('order_items')->insert([
            'order_id' => $orderId,
            'product_id' => $productId,
            'quantity' => 3,
            'sub_status' => 'confirmed',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->postJson('/api/webhook_json', [
            'invoice_key' => 'gateway-invoice-paid',
            'invoice_status' => 'failed',
        ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'paid');

        $this->assertSame(8, (int) DB::table('product')->where('id', $productId)->value('stock'));
        $this->assertSame('paid', DB::table('orders')->where('id', $orderId)->value('status'));
        $this->assertSame(
            'confirmed',
            DB::table('order_items')->where('order_id', $orderId)->value('sub_status')
        );
    }

    public function test_failed_callback_cancels_pending_rental_extension(): void
    {
        $orderId = DB::table('orders')->insertGetId([
            'doctor_id' => null,
            'order_type' => 'rental',
            'status' => 'paid',
            'invoice_key' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $itemId = DB::table('order_items')->insertGetId([
            'order_id' => $orderId,
            'product_id' => 1,
            'quantity' => 1,
            'sub_status' => 'confirmed',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('extend_rents')->insert([
            'item_id' => $itemId,
            'invoice_key' => 'gateway-extension-failed',
            'status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $callback = [
            'invoice_key' => 'gateway-extension-failed',
            'invoice_status' => 'failed',
        ];

        $this->postJson('/api/webhook_json', $callback)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'cancelled');

        $extensionAfterFirstCallback = DB::table('extend_rents')->where('item_id', $itemId)->first();
        $this->assertSame('cancelled', $extensionAfterFirstCallback->status);

        $this->postJson('/api/webhook_json', $callback)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'cancelled');

        $this->assertEquals(
            $extensionAfterFirstCallback,
            DB::table('extend_rents')->where('item_id', $itemId)->first()
        );
    }
}
