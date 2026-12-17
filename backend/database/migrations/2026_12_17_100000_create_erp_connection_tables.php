<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * POS ↔ ERP (docs/roadmap.md "Connect the POS to the ERP"). `erp_settings`: the one connection (ERP address and the API
 * client's credentials, the secret encrypted). Each closed shift waits in `erp_shift_uploads` (an outbox) until the ERP
 * has posted it; `erp_pull_runs` logs each pull of master data and stock. Locations map to an ERP POS store; products and
 * customers pulled from the ERP are marked.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('erp_settings', function (Blueprint $table) {
            $table->id();
            $table->boolean('enabled')->default(false);
            $table->string('base_url')->nullable();          // e.g. https://erp.example.com (the API is at /api/v1)
            $table->string('client_id', 100)->nullable();
            $table->text('client_secret')->nullable();       // encrypted
            $table->json('cursors')->nullable();             // updated_since per pulled list
            $table->timestamp('last_pull_at')->nullable();
            $table->timestamps();
        });

        Schema::table('locations', function (Blueprint $table) {
            $table->string('erp_store_code', 20)->nullable()->after('code');   // the ERP's POS store (Sales → POS Stores)
        });
        Schema::table('products', function (Blueprint $table) {
            $table->boolean('erp_synced')->default(false)->after('active');
        });
        Schema::table('customers', function (Blueprint $table) {
            $table->boolean('erp_synced')->default(false)->after('active');
        });

        Schema::create('erp_shift_uploads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shift_id')->unique()->constrained();
            $table->string('status', 10)->default('pending');   // pending | sending | posted | failed
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamp('next_attempt_at')->nullable();
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->unsignedBigInteger('erp_shift_id')->nullable();
            $table->string('message', 1000)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('posted_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'next_attempt_at']);
        });

        Schema::create('erp_pull_runs', function (Blueprint $table) {
            $table->id();
            $table->string('status', 10);                    // running | ok | failed
            $table->json('counts')->nullable();              // { products, customers, stock_adjusted, skipped }
            $table->string('message', 1000)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();
            $table->index('started_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('erp_pull_runs');
        Schema::dropIfExists('erp_shift_uploads');
        Schema::table('customers', fn (Blueprint $t) => $t->dropColumn('erp_synced'));
        Schema::table('products', fn (Blueprint $t) => $t->dropColumn('erp_synced'));
        Schema::table('locations', fn (Blueprint $t) => $t->dropColumn('erp_store_code'));
        Schema::dropIfExists('erp_settings');
    }
};
