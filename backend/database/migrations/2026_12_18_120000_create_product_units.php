<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// G2 Selling units: a product is sold by the piece (its base unit) and also by pack / box / case, each with its own
// barcode and price; stock stays in the base unit. A sale line keeps the unit and its factor as sold.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('name', 40);                         // what the receipt says: Pack of 6, Box, Case
            $table->decimal('factor', 12, 3);                   // base units in one: 6, 12, 24
            $table->string('barcode', 64)->nullable()->unique();
            $table->unsignedBigInteger('price')->nullable();    // centavos, VAT incl.; null = factor × the product's price
            $table->string('erp_uom', 20)->nullable();          // the ERP unit it came from (pulled units)
            $table->boolean('active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
            $table->index(['product_id', 'active']);
        });
        Schema::table('sale_lines', function (Blueprint $table) {
            $table->foreignId('unit_id')->nullable()->after('unit')->constrained('product_units')->nullOnDelete();
            $table->decimal('unit_factor', 12, 3)->default(1)->after('unit_id');   // base units per quantity (stock moves quantity × this)
        });
    }

    public function down(): void
    {
        Schema::table('sale_lines', function (Blueprint $table) {
            $table->dropConstrainedForeignId('unit_id');
            $table->dropColumn('unit_factor');
        });
        Schema::dropIfExists('product_units');
    }
};
