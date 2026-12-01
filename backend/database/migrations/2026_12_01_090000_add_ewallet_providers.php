<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// E-wallet payments name their provider (GCash / Maya / QR Ph / other) and carry a reference number; the
// store's merchant QR (an image, kept small) is shown on the payment screen for the customer to scan.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('store_settings', function (Blueprint $table) {
            $table->longText('ewallet_qr')->nullable();               // data:image/…;base64,…
            $table->string('ewallet_qr_label', 100)->nullable();       // e.g. "Scan with GCash, Maya or any QR Ph app"
        });
        Schema::table('sale_payments', function (Blueprint $table) {
            $table->string('provider', 20)->nullable()->after('method');   // ewallet: gcash | maya | qrph | other
        });
    }

    public function down(): void
    {
        Schema::table('sale_payments', fn (Blueprint $table) => $table->dropColumn('provider'));
        Schema::table('store_settings', fn (Blueprint $table) => $table->dropColumn(['ewallet_qr', 'ewallet_qr_label']));
    }
};
