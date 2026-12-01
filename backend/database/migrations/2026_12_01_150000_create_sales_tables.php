<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Sales and refunds (pos-domain → sales-payments.md, ph-compliance.md). A row is written once, in
// SaleService's transaction, and never updated: a refund is a new row (type `refund`) pointing at
// the original. Money is integer centavos; quantities decimal(12,3). Numbers are gap-free per
// terminal and type (allocated from the terminal's counter at completion).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales', function (Blueprint $table) {
            $table->id();
            $table->ulid('client_id')->unique();                         // made by the register: a retry is the same sale
            $table->string('type', 10);                                  // sale | refund
            $table->unsignedBigInteger('number');                        // per terminal + type
            $table->foreignId('terminal_id')->constrained();
            $table->foreignId('location_id')->constrained();
            $table->foreignId('user_id')->constrained();                 // the cashier
            $table->foreignId('original_sale_id')->nullable()->constrained('sales');  // refund → its sale
            $table->string('status', 12)->default('completed');
            $table->unsignedSmallInteger('vat_rate_bp');                 // 1200 = 12 %, as sold
            $table->decimal('discount_pct', 5, 2)->default(0);           // manual discount
            $table->unsignedBigInteger('subtotal');                      // Σ line gross (VAT-inclusive prices × qty)
            $table->unsignedBigInteger('discount_amount')->default(0);   // manual discount
            $table->unsignedBigInteger('sc_pwd_discount_amount')->default(0);
            $table->unsignedBigInteger('vat_exempt_amount')->default(0); // VAT taken off for SC/PWD
            $table->unsignedBigInteger('total');
            $table->unsignedBigInteger('vatable_sales')->default(0);     // net of VAT
            $table->unsignedBigInteger('vat_amount')->default(0);
            $table->unsignedBigInteger('vat_exempt_sales')->default(0);
            $table->unsignedBigInteger('zero_rated_sales')->default(0);
            $table->unsignedBigInteger('paid_amount');
            $table->unsignedBigInteger('change_amount')->default(0);
            // statutory discount (senior citizen / PWD): who claimed it
            $table->string('statutory_type', 20)->nullable();
            $table->string('statutory_name', 120)->nullable();
            $table->string('statutory_id_no', 50)->nullable();
            $table->string('statutory_tin', 30)->nullable();
            $table->string('reason', 255)->nullable();                   // refund reason
            $table->boolean('restocked')->default(false);                // refund: goods went back to stock
            $table->string('note', 500)->nullable();
            $table->timestamp('completed_at');
            $table->timestamps();
            $table->unique(['terminal_id', 'type', 'number']);
            $table->index(['type', 'completed_at']);
            $table->index(['location_id', 'completed_at']);
        });

        Schema::create('sale_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained()->cascadeOnDelete();
            $table->foreignId('original_line_id')->nullable()->constrained('sale_lines');  // refund line → sold line
            $table->foreignId('product_id')->constrained();
            // the product as sold (history must not change when the product does)
            $table->string('sku', 64);
            $table->string('name');
            $table->string('unit', 16);
            $table->string('tax_class', 20);                             // the product's class
            $table->string('invoice_class', 20);                         // where it counts on the invoice (SC/PWD vatable → exempt)
            $table->boolean('sc_pwd_applied')->default(false);
            $table->decimal('quantity', 12, 3);
            $table->unsignedBigInteger('unit_price');
            $table->unsignedBigInteger('gross_amount');                  // round(unit_price × qty)
            $table->unsignedBigInteger('discount_amount')->default(0);   // its share of the manual or SC/PWD discount
            $table->unsignedBigInteger('vat_exempt_amount')->default(0);
            $table->unsignedBigInteger('net_amount');                    // what the customer pays for the line
            $table->unsignedBigInteger('vat_amount')->default(0);        // VAT inside net_amount
        });

        Schema::create('sale_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained()->cascadeOnDelete();
            $table->string('method', 12);                                // cash | card | ewallet
            $table->unsignedBigInteger('amount');                        // tendered (cash may exceed: see sales.change_amount)
            $table->string('reference', 100)->nullable();                // card approval / e-wallet ref
        });

        Schema::table('stock_documents', function (Blueprint $table) {
            $table->foreignId('sale_id')->nullable()->after('user_id')->constrained('sales');
        });
    }

    public function down(): void
    {
        Schema::table('stock_documents', function (Blueprint $table) {
            $table->dropConstrainedForeignId('sale_id');
        });
        Schema::dropIfExists('sale_payments');
        Schema::dropIfExists('sale_lines');
        Schema::dropIfExists('sales');
    }
};
