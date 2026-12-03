<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Clients who joined the affiliate program (Billing → Affiliates, client area → Affiliates)
        Schema::create('affiliates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('code', 32)->unique(); // the ?ref= of their link
            $table->decimal('commission_percent', 5, 2)->nullable(); // null = Settings → Affiliates
            $table->boolean('active')->default(true);
            $table->unsignedInteger('clicks')->default(0); // new visitors their link brought
            $table->timestamps();
        });

        // The affiliate who brought a client (set when the client signs up through their link)
        Schema::table('clients', function (Blueprint $table) {
            $table->foreignId('affiliate_id')->nullable()->after('credit_cents')->index()->constrained()->nullOnDelete();
        });

        // A commission on the first payment of a referred client's service, credited after the waiting days
        Schema::create('affiliate_commissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('affiliate_id')->index()->constrained()->cascadeOnDelete();
            $table->foreignId('client_id')->nullable()->index()->constrained()->nullOnDelete(); // the referred client
            $table->foreignId('service_id')->nullable()->index()->constrained()->nullOnDelete();
            $table->foreignId('payment_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->decimal('percent', 5, 2);
            $table->integer('amount_cents'); // in the affiliate's currency
            $table->string('currency', 3);
            $table->string('status', 20)->index(); // App\Enums\CommissionStatus
            $table->date('available_on'); // credited on or after this day
            $table->foreignId('credit_transaction_id')->nullable()->index()->constrained()->nullOnDelete();
            $table->timestamp('credited_at')->nullable();
            $table->string('cancel_reason')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('affiliate_commissions');
        Schema::table('clients', function (Blueprint $table) {
            $table->dropForeign(['affiliate_id']);
            $table->dropIndex(['affiliate_id']);
            $table->dropColumn('affiliate_id');
        });
        Schema::dropIfExists('affiliates');
    }
};
