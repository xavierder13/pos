<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Purchase orders (draft → ordered → partial → received, or cancelled) received into stock through the
// inventory ledger; and stock counts (count sheet → one variance adjustment when posted).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_orders', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30)->unique();                     // PO-000001
            $table->foreignId('supplier_id')->constrained();
            $table->foreignId('location_id')->constrained();            // deliver to
            $table->string('status', 12)->default('draft');             // draft | ordered | partial | received | cancelled
            $table->date('expected_date')->nullable();
            $table->string('note', 1000)->nullable();
            $table->unsignedBigInteger('total')->default(0);            // Σ qty × unit cost, centavos
            $table->foreignId('user_id')->constrained();
            $table->timestamp('ordered_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
        });

        Schema::create('purchase_order_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained();
            $table->decimal('quantity', 12, 3);
            $table->decimal('received_quantity', 12, 3)->default(0);
            $table->unsignedBigInteger('unit_cost');
        });

        Schema::create('stock_counts', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30)->unique();                     // CNT-000001
            $table->foreignId('location_id')->constrained();
            $table->string('status', 10)->default('draft');             // draft | posted | cancelled
            $table->string('note', 1000)->nullable();
            $table->foreignId('user_id')->constrained();
            $table->timestamp('posted_at')->nullable();
            $table->foreignId('posted_by')->nullable()->constrained('users');
            $table->unsignedBigInteger('stock_document_id')->nullable();
            $table->timestamps();
        });

        Schema::create('stock_count_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_count_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained();
            $table->decimal('expected_quantity', 12, 3);                // on hand when the sheet was made
            $table->decimal('counted_quantity', 12, 3)->nullable();     // null = not counted (left alone)
            $table->decimal('variance', 12, 3)->nullable();             // counted − on hand at posting
            $table->unique(['stock_count_id', 'product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_count_lines');
        Schema::dropIfExists('stock_counts');
        Schema::dropIfExists('purchase_order_lines');
        Schema::dropIfExists('purchase_orders');
    }
};
