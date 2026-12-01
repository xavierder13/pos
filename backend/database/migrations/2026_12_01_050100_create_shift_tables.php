<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// A shift is a cash drawer session on one terminal (pos-domain → shifts-audit). One open shift per
// terminal; selling needs one. Closing freezes its numbers (the Z reading) in `summary`.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shifts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('terminal_id')->constrained();
            $table->foreignId('user_id')->constrained();                     // opened by
            $table->string('status', 10)->default('open');                   // open | closed
            $table->unsignedBigInteger('opening_float')->default(0);         // centavos
            $table->timestamp('opened_at');
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users');
            $table->bigInteger('expected_cash')->nullable();                 // frozen at close
            $table->unsignedBigInteger('counted_cash')->nullable();
            $table->bigInteger('cash_difference')->nullable();               // counted − expected
            $table->unsignedBigInteger('z_number')->nullable();              // per terminal
            $table->json('summary')->nullable();                             // the Z reading, frozen
            $table->string('notes', 1000)->nullable();
            $table->timestamps();
            $table->index(['terminal_id', 'status']);
        });

        Schema::create('cash_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shift_id')->constrained();
            $table->string('type', 10);                                      // pay_in | pay_out
            $table->unsignedBigInteger('amount');
            $table->string('reason', 255);
            $table->foreignId('user_id')->constrained();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_movements');
        Schema::dropIfExists('shifts');
    }
};
