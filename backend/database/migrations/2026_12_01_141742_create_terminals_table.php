<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// A till / POS machine at a store. BIR wants a gap-free invoice series and a non-resettable
// accumulated grand total per machine (pos-domain → ph-compliance.md), so the counters live here
// and only SaleService moves them, under lockForUpdate(). They are never edited through the API.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('terminals', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();                       // T1, MAIN-1: on invoices
            $table->string('name');
            $table->foreignId('location_id')->constrained();            // the store it sells from
            $table->string('machine_id', 50)->nullable();               // BIR MIN
            $table->string('serial_no', 50)->nullable();
            $table->string('ptu_no', 50)->nullable();                   // Permit to Use
            $table->unsignedBigInteger('last_invoice_no')->default(0);  // sales invoice series
            $table->unsignedBigInteger('last_refund_no')->default(0);   // refund series
            $table->unsignedBigInteger('accumulated_sales')->default(0);    // centavos, never reset
            $table->unsignedBigInteger('accumulated_refunds')->default(0);  // centavos, never reset
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('terminals');
    }
};
