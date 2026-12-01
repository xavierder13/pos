<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Opt-in tracking per product (pos-domain → catalog-inventory): `batch` keeps quantity per lot (lot number +
// expiry) per location and sells first-expiry-first-out; `serial` keeps each unit by serial number. The
// stock ledger stays the truth: a movement of a tracked product names its lot or serials, and stock_lots /
// stock_serials are caches written in the same transaction (like stock_levels).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('tracking', 10)->default('none')->after('track_stock');   // none | batch | serial
        });

        Schema::create('stock_lots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('location_id')->constrained()->cascadeOnDelete();
            $table->string('lot_no', 50);
            $table->date('expiry_date')->nullable();
            $table->decimal('quantity', 12, 3)->default(0);
            $table->timestamps();
            $table->unique(['product_id', 'location_id', 'lot_no']);
            $table->index(['expiry_date']);
        });

        Schema::create('stock_serials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('serial', 100);
            $table->foreignId('location_id')->nullable()->constrained();   // null when not in stock
            $table->string('status', 10)->default('in_stock');            // in_stock | sold | out
            $table->foreignId('sale_line_id')->nullable()->constrained();  // the sale that took it last
            $table->timestamps();
            $table->unique(['product_id', 'serial']);
            $table->index(['serial']);
        });

        Schema::table('stock_movements', function (Blueprint $table) {
            $table->foreignId('lot_id')->nullable()->after('location_id')->constrained('stock_lots');
            $table->json('serials')->nullable()->after('lot_id');
        });

        Schema::table('sale_lines', function (Blueprint $table) {
            $table->json('lots')->nullable()->after('modifiers');      // [{ lot_id, lot_no, expiry_date, quantity }]
            $table->json('serials')->nullable()->after('lots');        // [serial, …]
        });
    }

    public function down(): void
    {
        Schema::table('sale_lines', fn (Blueprint $table) => $table->dropColumn(['lots', 'serials']));
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->dropConstrainedForeignId('lot_id');
            $table->dropColumn('serials');
        });
        Schema::dropIfExists('stock_serials');
        Schema::dropIfExists('stock_lots');
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('tracking'));
    }
};
