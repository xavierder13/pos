<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // the default password lifetime (Session Settings); a user may override it or never expire
        Schema::table('session_settings', function (Blueprint $table) {
            $table->unsignedSmallInteger('password_expiry_days')->default(90)->after('session_lifetime_minutes');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->boolean('password_never_expires')->default(false)->after('must_change_password');
            $table->unsignedSmallInteger('password_expiry_days')->nullable()->after('password_never_expires');   // null = the default
            $table->timestamp('password_changed_at')->nullable()->after('password_expiry_days');
        });

        // existing passwords start a full period today, so nobody is locked out by the upgrade
        DB::table('users')->update(['password_changed_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['password_never_expires', 'password_expiry_days', 'password_changed_at']));
        Schema::table('session_settings', fn (Blueprint $table) => $table->dropColumn('password_expiry_days'));
    }
};
