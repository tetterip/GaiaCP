<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What the set up asked of the server or registrar, or found there without having asked (Service::askedFor())
        Schema::table('services', function (Blueprint $table) {
            $table->json('setup_request')->nullable()->after('auto_setup');
        });
    }

    public function down(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->dropColumn('setup_request');
        });
    }
};
