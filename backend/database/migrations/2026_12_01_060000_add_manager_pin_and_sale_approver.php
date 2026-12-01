<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Manager override at the till: a user's POS PIN (hashed, set on their profile) lets them approve what the
// cashier may not do (a discount above the limit, a return); the sale records who approved it.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('pos_pin')->nullable()->after('password');
        });
        Schema::table('sales', function (Blueprint $table) {
            $table->foreignId('approved_by')->nullable()->after('user_id')->constrained('users');
        });
    }

    public function down(): void
    {
        Schema::table('sales', fn (Blueprint $table) => $table->dropConstrainedForeignId('approved_by'));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('pos_pin'));
    }
};
