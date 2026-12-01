<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// A buyer the store knows: for loyalty points, buyer details on invoices (TIN) and a senior / PWD
// ID kept on file (Data Privacy Act: only what's needed, permission-gated).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();                // CUS-000001
            $table->string('name');
            $table->string('phone', 30)->nullable()->index();
            $table->string('email')->nullable();
            $table->string('address', 500)->nullable();
            $table->string('tin', 30)->nullable();
            $table->string('sc_pwd_type', 10)->nullable();       // senior | pwd
            $table->string('sc_pwd_id', 50)->nullable();
            $table->bigInteger('points')->default(0);            // loyalty balance (whole points)
            $table->text('notes')->nullable();
            $table->boolean('active')->default(true);
            $table->index('name');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customers');
    }
};
