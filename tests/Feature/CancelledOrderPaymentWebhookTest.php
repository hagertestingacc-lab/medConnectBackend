<?php

namespace Tests\Feature;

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
}
