<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// One row: the business on the invoice (BIR header), tax mode, statutory discount, cashier discount
// limit and loyalty. Read by the register and receipts; edited in Settings → Store.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('store_settings', function (Blueprint $table) {
            $table->id();
            $table->string('business_name')->default('My Store');        // registered name
            $table->string('trade_name')->nullable();                     // business style
            $table->string('address', 500)->nullable();
            $table->string('tin', 30)->nullable();
            $table->string('branch_code', 10)->default('000');
            $table->boolean('vat_registered')->default(true);             // false: non-VAT, invoices show no VAT
            $table->unsignedSmallInteger('vat_rate_bp')->default(1200);   // basis points: 1200 = 12 %
            $table->unsignedSmallInteger('sc_pwd_discount_bp')->default(2000);
            $table->unsignedSmallInteger('max_discount_bp')->default(2000);   // above it: sale-discount-override
            $table->boolean('loyalty_enabled')->default(false);
            $table->unsignedInteger('points_earn_per')->default(10000);   // centavos spent per point (₱100)
            $table->unsignedInteger('point_value')->default(100);         // centavos one point is worth (₱1)
            $table->string('receipt_header', 500)->nullable();
            $table->string('receipt_footer', 500)->nullable();
            $table->timestamps();
        });

        DB::table('store_settings')->insert(['created_at' => now(), 'updated_at' => now()]);
    }

    public function down(): void
    {
        Schema::dropIfExists('store_settings');
    }
};
