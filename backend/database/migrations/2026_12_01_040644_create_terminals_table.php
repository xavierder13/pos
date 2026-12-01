<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// A register (till / POS machine) at a store location. Its invoice and return numbers are sequences
// of their own, allocated at completion so they stay gap-free (pos-domain → ph-compliance). The
// accumulated grand total only ever grows (BIR: non-resettable); returns and voids are reported apart.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('terminals', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();                       // prefix of its invoice numbers: MAIN01
            $table->string('name')->unique();
            $table->foreignId('location_id')->constrained();            // the store it sells from
            $table->string('machine_id', 50)->nullable();               // BIR MIN
            $table->string('serial_no', 50)->nullable();
            $table->string('ptu_number', 50)->nullable();               // BIR Permit to Use
            $table->unsignedBigInteger('next_invoice_no')->default(1);
            $table->unsignedBigInteger('next_return_no')->default(1);
            $table->unsignedBigInteger('next_z_no')->default(1);
            $table->unsignedBigInteger('grand_total')->default(0);      // centavos, never reset
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('terminals');
    }
};
