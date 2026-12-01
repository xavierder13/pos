<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Business-type features as configuration (pos-domain invariant 8):
// - modifier groups (F&B add-ons / options: "Size", "Add-ons", "Sugar level") with their modifiers (a price
//   delta in centavos, may be 0), attached to products; a sale line snapshots the chosen ones.
// - variants: a product may be the variant of a parent (Shirt → Shirt · Small); each variant is its own SKU,
//   price and stock; the parent only groups them on the register.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('modifier_groups', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->unsignedSmallInteger('min_select')->default(0);    // 1 = required
            $table->unsignedSmallInteger('max_select')->default(1);    // 0 = no limit
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('modifiers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('modifier_group_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->unsignedBigInteger('price')->default(0);           // added to the line's unit price
            $table->unsignedSmallInteger('sort')->default(0);
            $table->boolean('active')->default(true);
        });

        Schema::create('modifier_group_product', function (Blueprint $table) {
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('modifier_group_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->primary(['product_id', 'modifier_group_id']);
        });

        Schema::table('products', function (Blueprint $table) {
            $table->foreignId('parent_id')->nullable()->after('category_id')->constrained('products');
            $table->string('variant_name', 100)->nullable()->after('parent_id');
        });

        Schema::table('sale_lines', function (Blueprint $table) {
            $table->json('modifiers')->nullable()->after('price');     // [{ id, group, name, price }] at sale time
        });
    }

    public function down(): void
    {
        Schema::table('sale_lines', fn (Blueprint $table) => $table->dropColumn('modifiers'));
        Schema::table('products', function (Blueprint $table) {
            $table->dropConstrainedForeignId('parent_id');
            $table->dropColumn('variant_name');
        });
        Schema::dropIfExists('modifier_group_product');
        Schema::dropIfExists('modifiers');
        Schema::dropIfExists('modifier_groups');
    }
};
