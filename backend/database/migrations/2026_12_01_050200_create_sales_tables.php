<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Sales and returns (pos-domain → sales-payments, ph-compliance). A sale is written once, complete:
// header + lines + payments + stock movements in one transaction, its number allocated then. It never
// changes afterwards, except a void (status, while its shift is open) which keeps every amount. A
// return is a new document (type `return`) pointing at the original; amounts are stored positive and
// reports subtract them. The id is a ULID the register makes, so a retried POST is one sale.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('number', 40)->unique();                           // MAIN01-00000001 / MAIN01-R00000001
            $table->string('type', 10)->default('sale');                      // sale | return
            $table->foreignUlid('original_sale_id')->nullable()->constrained('sales');
            $table->foreignId('terminal_id')->constrained();
            $table->foreignId('location_id')->constrained();
            $table->foreignId('shift_id')->nullable()->constrained();
            $table->foreignId('user_id')->constrained();                      // cashier
            $table->foreignId('customer_id')->nullable()->constrained();
            $table->string('status', 10)->default('completed');               // completed | voided
            $table->boolean('vat_registered')->default(true);                 // the store's mode at the time
            $table->decimal('discount_pct', 5, 2)->default(0);
            $table->string('statutory_type', 10)->nullable();                 // senior | pwd
            $table->string('statutory_id_no', 50)->nullable();
            $table->string('statutory_name')->nullable();
            // money: integer centavos
            $table->unsignedBigInteger('subtotal');                           // Σ price × qty
            $table->unsignedBigInteger('discount_amount')->default(0);        // the % discount
            $table->unsignedBigInteger('statutory_discount')->default(0);     // senior / PWD 20 %
            $table->unsignedBigInteger('vat_exemption')->default(0);          // VAT removed for senior / PWD
            $table->unsignedBigInteger('vatable_sales')->default(0);          // net of VAT
            $table->unsignedBigInteger('vat_amount')->default(0);
            $table->unsignedBigInteger('exempt_sales')->default(0);
            $table->unsignedBigInteger('zero_rated_sales')->default(0);
            $table->unsignedBigInteger('total');
            $table->unsignedBigInteger('paid_amount')->default(0);
            $table->unsignedBigInteger('change_amount')->default(0);
            $table->unsignedInteger('points_earned')->default(0);
            $table->unsignedInteger('points_redeemed')->default(0);
            $table->string('reason', 255)->nullable();                        // return reason
            $table->string('note', 500)->nullable();
            $table->unsignedBigInteger('stock_document_id')->nullable();
            $table->timestamp('completed_at');
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users');
            $table->string('void_reason', 255)->nullable();
            $table->timestamps();
            $table->index(['completed_at']);
            $table->index(['terminal_id', 'completed_at']);
            $table->index(['shift_id']);
        });

        Schema::create('sale_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('sale_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained();
            $table->foreignId('original_line_id')->nullable()->constrained('sale_lines');   // a return line → the line sold
            // snapshot at sale time: history never follows later product edits
            $table->string('sku', 64);
            $table->string('name');
            $table->string('unit', 16);
            $table->string('tax_class', 20);
            $table->boolean('sc_pwd_eligible')->default(false);
            $table->unsignedBigInteger('price');
            $table->decimal('quantity', 12, 3);
            $table->unsignedBigInteger('gross');                    // price × qty, rounded
            $table->unsignedBigInteger('discount_amount')->default(0);
            $table->unsignedBigInteger('statutory_discount')->default(0);
            $table->unsignedBigInteger('vat_exemption')->default(0);
            $table->unsignedBigInteger('vat_amount')->default(0);
            $table->unsignedBigInteger('net_total');                // what the customer pays for the line
            $table->decimal('returned_quantity', 12, 3)->default(0);
            $table->boolean('restock')->default(true);              // return lines: put back on the shelf
        });

        Schema::create('sale_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('sale_id')->constrained()->cascadeOnDelete();
            $table->string('method', 20);                            // cash | card | ewallet | points
            $table->unsignedBigInteger('amount');                    // applied to the sale (cash: tendered − change)
            $table->unsignedBigInteger('tendered')->nullable();      // cash handed over
            $table->string('reference', 100)->nullable();            // card approval / e-wallet ref
        });

        // a parked sale another terminal of the store can resume; the register's own ticket shape
        Schema::create('held_sales', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('location_id')->constrained();
            $table->foreignId('terminal_id')->nullable()->constrained();
            $table->foreignId('user_id')->constrained();
            $table->string('label', 100)->nullable();
            $table->json('payload');
            $table->unsignedBigInteger('total');
            $table->timestamps();
        });

        Schema::table('stock_documents', function (Blueprint $table) {
            $table->foreignId('supplier_id')->nullable()->after('supplier')->constrained();
            $table->unsignedBigInteger('purchase_order_id')->nullable()->after('supplier_id');
            $table->string('sale_id', 26)->nullable()->after('purchase_order_id')->index();
        });
    }

    public function down(): void
    {
        Schema::table('stock_documents', function (Blueprint $table) {
            $table->dropConstrainedForeignId('supplier_id');
            $table->dropColumn(['purchase_order_id', 'sale_id']);
        });
        Schema::dropIfExists('held_sales');
        Schema::dropIfExists('sale_payments');
        Schema::dropIfExists('sale_lines');
        Schema::dropIfExists('sales');
    }
};
