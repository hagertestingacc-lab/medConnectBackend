<?php

namespace Tests\Feature;

use App\Models\AllUserPart\AllUser;
use App\Models\ProductPart\Product;
use Carbon\Carbon;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProductRestockDateTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));

        Schema::create('product', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('stock');
            $table->boolean('is_archive')->default(false);
            $table->boolean('is_rentable')->default(false);
            $table->date('restock_date')->nullable();
            $table->timestamps();
        });

        Schema::create('productRentalDetails', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->unsignedInteger('stock_units')->default(0);
        });

        Schema::create('user', function (Blueprint $table): void {
            $table->id();
            $table->string('role');
            $table->string('status');
            $table->string('fullname');
            $table->string('email');
            $table->string('password');
            $table->timestamps();
        });

        Schema::create('doctors', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_table_id');
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_past_restock_date_reads_as_null_without_updating_the_product(): void
    {
        Carbon::setTestNow('2026-04-10 12:00:00');
        $pastDate = '2026-04-09';
        $futureDate = '2026-04-11';

        $pastProductId = $this->createProduct($pastDate);
        $futureProductId = $this->createProduct($futureDate);
        $nullProductId = $this->createProduct(null);
        $updates = [];

        DB::listen(function (QueryExecuted $query) use (&$updates): void {
            if (preg_match('/^\s*update\s+["`]?product["`]?/i', $query->sql) === 1) {
                $updates[] = $query->sql;
            }
        });

        $pastProduct = Product::findOrFail($pastProductId);
        $futureProduct = Product::findOrFail($futureProductId);
        $nullProduct = Product::findOrFail($nullProductId);

        $this->assertNull($pastProduct->restock_date);
        $this->assertNull($pastProduct->toArray()['restock_date']);
        $this->assertSame($pastDate, DB::table('product')->where('id', $pastProductId)->value('restock_date'));

        $this->assertSame($futureDate, $futureProduct->restock_date->toDateString());
        $this->assertSame(
            Carbon::parse($futureDate)->startOfDay()->toJSON(),
            $futureProduct->toArray()['restock_date']
        );

        $this->assertNull($nullProduct->restock_date);
        $this->assertNull($nullProduct->toArray()['restock_date']);
        $this->assertSame([], $updates);
    }

    public function test_archive_sweep_archives_past_dates_without_clearing_them(): void
    {
        Carbon::setTestNow('2026-04-10 12:00:00');

        $yesterdayId = $this->createProduct('2026-04-09', 0);
        $todayId = $this->createProduct('2026-04-10', 0);
        $tomorrowId = $this->createProduct('2026-04-11', 0);
        $nullId = $this->createProduct(null, 0);

        $this->assertSame(3, Product::archiveOutOfStockProducts());

        $this->assertSame('2026-04-09', DB::table('product')->where('id', $yesterdayId)->value('restock_date'));
        $this->assertSame('2026-04-10', DB::table('product')->where('id', $todayId)->value('restock_date'));
        $this->assertSame('2026-04-11', DB::table('product')->where('id', $tomorrowId)->value('restock_date'));
        $this->assertNull(DB::table('product')->where('id', $nullId)->value('restock_date'));

        $this->assertTrue((bool) DB::table('product')->where('id', $yesterdayId)->value('is_archive'));
        $this->assertTrue((bool) DB::table('product')->where('id', $todayId)->value('is_archive'));
        $this->assertFalse((bool) DB::table('product')->where('id', $tomorrowId)->value('is_archive'));
        $this->assertTrue((bool) DB::table('product')->where('id', $nullId)->value('is_archive'));
    }

    public function test_restock_request_rejects_past_date_the_same_as_null_date(): void
    {
        Carbon::setTestNow('2026-04-10 12:00:00');

        $userId = DB::table('user')->insertGetId([
            'role' => 'doctor',
            'status' => 'active',
            'fullname' => 'Test Doctor',
            'email' => 'doctor@example.test',
            'password' => 'password',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('doctors')->insert([
            'user_table_id' => $userId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Sanctum::actingAs(AllUser::findOrFail($userId), ['doctor']);

        $pastProductId = $this->createProduct('2026-04-09', 0);
        $nullProductId = $this->createProduct(null, 0);
        $expectedResponse = [
            'success' => false,
            'error' => 'The product restock date not ava.',
        ];

        $pastResponse = $this->postJson("/api/v1/restock-notification/request/{$pastProductId}")
            ->assertUnprocessable()
            ->assertExactJson($expectedResponse);
        $nullResponse = $this->postJson("/api/v1/restock-notification/request/{$nullProductId}")
            ->assertUnprocessable()
            ->assertExactJson($expectedResponse);

        $this->assertSame($nullResponse->getContent(), $pastResponse->getContent());
        $this->assertSame(
            '2026-04-09',
            DB::table('product')->where('id', $pastProductId)->value('restock_date')
        );
    }

    private function createProduct(?string $restockDate, int $stock = 1): int
    {
        return DB::table('product')->insertGetId([
            'stock' => $stock,
            'is_archive' => false,
            'is_rentable' => false,
            'restock_date' => $restockDate,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
