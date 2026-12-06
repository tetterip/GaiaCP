<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Three lookups that read the whole table (1.0 code review, O7): a service by its domain (orders, the API, transfers,
 * the WordPress list), a hosting account by its username (new usernames, Compare with the server) and the activity
 * log by date (System health's last week, the log clean-up, the Activity page's date filter).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->index('domain');
            $table->index('username');
        });
        Schema::table('activity_logs', fn (Blueprint $table) => $table->index('created_at'));
    }

    public function down(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->dropIndex(['domain']);
            $table->dropIndex(['username']);
        });
        Schema::table('activity_logs', fn (Blueprint $table) => $table->dropIndex(['created_at']));
    }
};
