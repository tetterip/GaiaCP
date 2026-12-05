<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A client who signed up through an affiliate's link from an address that affiliate signed in from
        Schema::table('clients', function (Blueprint $table) {
            $table->boolean('affiliate_same_address')->default(false)->after('affiliate_id');
        });

        // Its commissions wait for an admin (Billing → Affiliates → Commissions) instead of the daily run
        Schema::table('affiliate_commissions', function (Blueprint $table) {
            $table->boolean('held')->default(false)->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('affiliate_commissions', function (Blueprint $table) {
            $table->dropColumn('held');
        });
        Schema::table('clients', function (Blueprint $table) {
            $table->dropColumn('affiliate_same_address');
        });
    }
};
