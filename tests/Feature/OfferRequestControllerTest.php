<?php

namespace Tests\Feature;

use App\Models\AllUserPart\AllUser;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OfferRequestControllerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));

        Schema::create('user', function (Blueprint $table): void {
            $table->id();
            $table->string('role');
            $table->string('fullname');
            $table->string('email');
            $table->string('password');
            $table->string('address');
            $table->string('status')->default('active');
            $table->timestamps();
        });

        Schema::create('supplier', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_table_id');
            $table->timestamps();
        });

        Schema::create('doctors', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_table_id');
            $table->timestamps();
        });

        Schema::create('customRequest', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('doctor_id');
            $table->text('additionalDetails')->nullable();
            $table->decimal('budget', 10, 2)->nullable();
            $table->text('item');
            $table->string('type');
            $table->date('expires_at');
            $table->date('rent_start_date')->nullable();
            $table->date('rent_end_date')->nullable();
            $table->string('status');
            $table->timestamps();
        });

        Schema::create('offerRequest', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('request_id');
            $table->unsignedBigInteger('supplier_id');
            $table->decimal('price', 10, 2);
            $table->integer('delivery_days');
            $table->text('notes')->nullable();
            $table->string('status');
            $table->timestamps();
        });
    }

    public function test_supplier_sees_only_the_route_bound_offer(): void
    {
        $now = now();
        $supplierAUserId = DB::table('user')->insertGetId([
            'role' => 'supplier',
            'fullname' => 'Supplier A',
            'email' => 'supplier-a@example.test',
            'password' => 'password',
            'address' => 'Supplier A address',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $supplierBUserId = DB::table('user')->insertGetId([
            'role' => 'supplier',
            'fullname' => 'Supplier B',
            'email' => 'supplier-b@example.test',
            'password' => 'password',
            'address' => 'Supplier B address',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $supplierAId = DB::table('supplier')->insertGetId([
            'user_table_id' => $supplierAUserId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $supplierBId = DB::table('supplier')->insertGetId([
            'user_table_id' => $supplierBUserId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $doctorUserId = DB::table('user')->insertGetId([
            'role' => 'doctor',
            'fullname' => 'Requesting Doctor',
            'email' => 'doctor@example.test',
            'password' => 'password',
            'address' => 'Doctor address',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $doctorId = DB::table('doctors')->insertGetId([
            'user_table_id' => $doctorUserId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $requestId = DB::table('customRequest')->insertGetId([
            'doctor_id' => $doctorId,
            'additionalDetails' => 'Doctor request details',
            'budget' => 100,
            'item' => json_encode(['name' => 'Equipment']),
            'type' => 'tools',
            'expires_at' => $now->toDateString(),
            'rent_start_date' => null,
            'rent_end_date' => null,
            'status' => 'open',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $offerAId = DB::table('offerRequest')->insertGetId([
            'request_id' => $requestId,
            'supplier_id' => $supplierAId,
            'price' => 80,
            'delivery_days' => 3,
            'notes' => 'Supplier A offer',
            'status' => 'pending',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $offerBId = DB::table('offerRequest')->insertGetId([
            'request_id' => $requestId,
            'supplier_id' => $supplierBId,
            'price' => 70,
            'delivery_days' => 5,
            'notes' => 'Supplier B private offer',
            'status' => 'pending',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        Sanctum::actingAs(AllUser::findOrFail($supplierAUserId), ['supplier']);

        $this->getJson("/api/v1/offerRequest/supplier/show/order/{$offerAId}")
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $offerAId)
            ->assertJsonPath('data.0.supplier_id', $supplierAId)
            ->assertJsonMissing(['id' => $offerBId])
            ->assertJsonMissing(['supplier_id' => $supplierBId])
            ->assertJsonMissing(['notes' => 'Supplier B private offer']);
    }
}
