<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Per-branch BIR details: each store is registered separately with its RDO (own branch code, its address), and each
// invoice / reading keeps the header it was issued under (a reprint prints the same).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('locations', function (Blueprint $table) {
            $table->string('bir_branch_code', 5)->nullable()->after('erp_store_code');   // the TIN's branch part: 00000 head office, 00001 …
        });
        Schema::table('sales', function (Blueprint $table) {
            $table->json('issuer')->nullable()->after('vat_registered');   // { business_name, trade_name, address, tin, branch_code } as printed
        });
    }

    public function down(): void
    {
        Schema::table('locations', fn (Blueprint $table) => $table->dropColumn('bir_branch_code'));
        Schema::table('sales', fn (Blueprint $table) => $table->dropColumn('issuer'));
    }
};
