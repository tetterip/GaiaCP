<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A hosting product / service whose account is a reseller on the panel (App\Provisioning\ProvisionsResellers),
        // and the reseller's privileges where the panel names them apart from the package (WHM's ACL list)
        Schema::table('products', function (Blueprint $table) {
            $table->boolean('reseller')->default(false)->after('package');
            $table->string('reseller_acl')->nullable()->after('reseller');
        });

        Schema::table('services', function (Blueprint $table) {
            $table->boolean('reseller')->default(false)->after('package');
            $table->string('reseller_acl')->nullable()->after('reseller');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['reseller', 'reseller_acl']);
        });

        Schema::table('services', function (Blueprint $table) {
            $table->dropColumn(['reseller', 'reseller_acl']);
        });
    }
};
