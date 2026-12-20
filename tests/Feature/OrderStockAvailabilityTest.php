<?php

namespace Tests\Feature;

use App\Models\DoctorPart\Doctor;
use App\Models\Order;
use App\Models\ProductPart\Product;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class OrderStockAvailabilityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));

        Schema::create('doctors', function (Blueprint $table): void {
            $table->id();
            $table->timestamps();
        });

        Schema::create('product', function (Blueprint $table): void {
            $table->id();
            $table->decimal('price', 10, 2)->default(0);
            $table->integer('stock');
            $table->boolean('is_rentable')->default(false);
            $table->timestamps();
        });

        Schema::create('cart', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('doctor_id');
            $table->unsignedBigInteger('product_id');
            $table->integer('quantity');
            $table->string('type')->default('sale');
            $table->date('rental_start_date')->nullable();
            $table->date('rental_end_date')->nullable();
            $table->timestamps();
        });

        Schema::create('orders', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('doctor_id');
            $table->string('order_type');
            $table->string('order_issue')->default('None');
            $table->decimal('subtotal', 10, 2);
            $table->decimal('total', 10, 2);
            $table->string('invoice_key')->nullable();
            $table->string('invoice_number')->unique();
            $table->string('status');
            $table->timestamps();
        });

        Schema::create('order_items', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('product_id');
            $table->integer('quantity');
            $table->decimal('unit_price', 10, 2);
            $table->decimal('final_price', 10, 2);
            $table->date('rental_start')->nullable();
            $table->date('rental_end')->nullable();
            $table->string('sub_status')->nullable();
            $table->timestamps();
        });

        Schema::create('equipment_list_items', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->boolean('is_ava')->default(true);
        });

        Schema::create('productRentalDetails', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->decimal('price_daily', 10, 2);
            $table->integer('minimum_rental_days')->default(1);
            $table->integer('maximum_rental_days')->default(365);
            $table->integer('available_units');
            $table->integer('stock_units')->default(1);
            $table->timestamps();
        });
    }

    public function test_second_sale_order_is_rejected_when_only_one_unit_was_available(): void
    {
        $now = now();
        $doctorAId = DB::table('doctors')->insertGetId([
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $doctorBId = DB::table('doctors')->insertGetId([
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $productId = DB::table('product')->insertGetId([
            'price' => 25,
            'stock' => 1,
            'is_rentable' => false,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        foreach ([$doctorAId, $doctorBId] as $doctorId) {
            DB::table('cart')->insert([
                'doctor_id' => $doctorId,
                'product_id' => $productId,
                'quantity' => 1,
                'type' => 'sale',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        Order::makeCartOrder(Doctor::findOrFail($doctorAId), ['payment_type' => 'cash']);
        $secondOrder = Order::makeCartOrder(Doctor::findOrFail($doctorBId), ['payment_type' => 'cash']);

        $this->assertSame([
            'success' => false,
            'error' => 'Insufficient stock for purchase.',
            'stock' => 0,
            'order_items' => 1,
        ], [
            'success' => $secondOrder['success'],
            'error' => $secondOrder['error'] ?? null,
            'stock' => (int) DB::table('product')->where('id', $productId)->value('stock'),
            'order_items' => DB::table('order_items')->where('product_id', $productId)->count(),
        ]);
    }

    public function test_sale_and_rental_orders_created_in_the_same_second_have_unique_invoice_numbers(): void
    {
        $now = now();
        $saleDoctorId = DB::table('doctors')->insertGetId([
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $rentalDoctorId = DB::table('doctors')->insertGetId([
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $saleProductId = DB::table('product')->insertGetId([
            'price' => 25,
            'stock' => 1,
            'is_rentable' => false,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $rentalProductId = DB::table('product')->insertGetId([
            'price' => 25,
            'stock' => 1,
            'is_rentable' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('cart')->insert([
            'doctor_id' => $saleDoctorId,
            'product_id' => $saleProductId,
            'quantity' => 1,
            'type' => 'sale',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('productRentalDetails')->insert([
            'product_id' => $rentalProductId,
            'price_daily' => 10,
            'minimum_rental_days' => 1,
            'maximum_rental_days' => 30,
            'available_units' => 1,
            'stock_units' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $previousSecond = time();
        while (time() === $previousSecond) {
            usleep(1000);
        }

        $saleOrder = Order::makeCartOrder(Doctor::findOrFail($saleDoctorId), ['payment_type' => 'cash']);
        $rentalOrder = Order::makeRentalOrder(Doctor::findOrFail($rentalDoctorId), [
            'payment_type' => 'cash',
            'product_id' => $rentalProductId,
            'quantity' => 1,
            'rental_start_date' => '2026-12-21',
            'rental_end_date' => '2026-12-22',
        ]);
        $saleInvoiceNumber = $saleOrder['data']->invoice_number;
        $rentalInvoiceNumber = $rentalOrder['data']->invoice_number;

        $this->assertTrue($saleOrder['success']);
        $this->assertTrue($rentalOrder['success']);
        $this->assertMatchesRegularExpression('/^INV-\d{10}-\d{4}$/', $saleInvoiceNumber);
        $this->assertMatchesRegularExpression('/^INV-\d{10}-\d{4}$/', $rentalInvoiceNumber);
        $this->assertSame(substr($saleInvoiceNumber, 0, 14), substr($rentalInvoiceNumber, 0, 14));
        $this->assertNotSame($saleInvoiceNumber, $rentalInvoiceNumber);
    }

    public function test_second_rental_order_is_rejected_when_only_one_unit_was_available(): void
    {
        $now = now();
        $doctorAId = DB::table('doctors')->insertGetId([
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $doctorBId = DB::table('doctors')->insertGetId([
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $productId = DB::table('product')->insertGetId([
            'price' => 25,
            'stock' => 1,
            'is_rentable' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('productRentalDetails')->insert([
            'product_id' => $productId,
            'price_daily' => 10,
            'minimum_rental_days' => 1,
            'maximum_rental_days' => 30,
            'available_units' => 1,
            'stock_units' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $rental = [
            'payment_type' => 'cash',
            'product_id' => $productId,
            'quantity' => 1,
            'rental_start_date' => '2026-12-21',
            'rental_end_date' => '2026-12-22',
        ];

        Order::makeRentalOrder(Doctor::findOrFail($doctorAId), $rental);
        $secondOrder = Order::makeRentalOrder(Doctor::findOrFail($doctorBId), $rental);

        $this->assertSame([
            'success' => false,
            'error' => 'Insufficient stock for rent',
            'available_units' => 0,
            'rental_items' => 1,
        ], [
            'success' => $secondOrder['success'],
            'error' => $secondOrder['error'] ?? null,
            'available_units' => (int) DB::table('productRentalDetails')
                ->where('product_id', $productId)
                ->value('available_units'),
            'rental_items' => DB::table('order_items')
                ->where('product_id', $productId)
                ->whereNotNull('rental_start')
                ->count(),
        ]);
    }

    public function test_stale_sale_product_stock_is_rejected_without_creating_an_order_item(): void
    {
        $now = now();
        $doctorId = DB::table('doctors')->insertGetId([
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $productId = DB::table('product')->insertGetId([
            'price' => 25,
            'stock' => 1,
            'is_rentable' => false,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('cart')->insert([
            'doctor_id' => $doctorId,
            'product_id' => $productId,
            'quantity' => 1,
            'type' => 'sale',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $doctorWithStaleProduct = Doctor::with('cart.product')->findOrFail($doctorId);
        $this->assertSame(1, $doctorWithStaleProduct->cart->first()->product->stock);
        DB::table('product')->where('id', $productId)->update(['stock' => 0]);

        $result = Order::makeCartOrder($doctorWithStaleProduct, ['payment_type' => 'cash']);

        $this->assertSame([
            'success' => false,
            'error' => 'Insufficient stock for purchase.',
            'stock' => 0,
            'orders' => 0,
            'order_items' => 0,
        ], [
            'success' => $result['success'],
            'error' => $result['error'] ?? null,
            'stock' => (int) DB::table('product')->where('id', $productId)->value('stock'),
            'orders' => DB::table('orders')->count(),
            'order_items' => DB::table('order_items')->where('product_id', $productId)->count(),
        ]);
    }

    public function test_stale_rental_availability_is_rejected_without_creating_a_rental_item(): void
    {
        $now = now();
        $doctorId = DB::table('doctors')->insertGetId([
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $productId = DB::table('product')->insertGetId([
            'price' => 25,
            'stock' => 1,
            'is_rentable' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('productRentalDetails')->insert([
            'product_id' => $productId,
            'price_daily' => 10,
            'minimum_rental_days' => 1,
            'maximum_rental_days' => 30,
            'available_units' => 1,
            'stock_units' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $staleProduct = Product::with('rentalDetails')->findOrFail($productId);
        $this->assertSame(1, $staleProduct->rentalDetails->available_units);
        DB::table('productRentalDetails')
            ->where('product_id', $productId)
            ->update(['available_units' => 0]);

        $result = Order::makeRentalOrder(Doctor::findOrFail($doctorId), [
            'payment_type' => 'cash',
            'product_id' => $productId,
            'quantity' => 1,
            'rental_start_date' => '2026-12-21',
            'rental_end_date' => '2026-12-22',
        ], $staleProduct);

        $this->assertSame([
            'success' => false,
            'error' => 'Insufficient stock for rent',
            'available_units' => 0,
            'orders' => 0,
            'rental_items' => 0,
        ], [
            'success' => $result['success'],
            'error' => $result['error'] ?? null,
            'available_units' => (int) DB::table('productRentalDetails')
                ->where('product_id', $productId)
                ->value('available_units'),
            'orders' => DB::table('orders')->count(),
            'rental_items' => DB::table('order_items')
                ->where('product_id', $productId)
                ->whereNotNull('rental_start')
                ->count(),
        ]);
    }
}
