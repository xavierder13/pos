<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// G1: the drawer counted by bill and coin at close (kept on the shift and its Z), and blind close (the cashier counts
// before seeing the expected cash).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shifts', function (Blueprint $table) {
            $table->json('cash_count')->nullable()->after('counted_cash');   // [{ value: 100000, pieces: 3 }, …] largest first, centavos
        });
        Schema::table('store_settings', function (Blueprint $table) {
            $table->boolean('blind_close')->default(false)->after('max_discount_bp');
        });
    }

    public function down(): void
    {
        Schema::table('shifts', fn (Blueprint $table) => $table->dropColumn('cash_count'));
        Schema::table('store_settings', fn (Blueprint $table) => $table->dropColumn('blind_close'));
    }
};
