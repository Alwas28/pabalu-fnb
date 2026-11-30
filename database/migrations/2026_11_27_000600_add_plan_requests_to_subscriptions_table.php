<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Permintaan paket dari owner (saat onboarding atau dari halaman Langganan).
 * Paket berbayar baru aktif setelah super admin memverifikasi pembayaran; sampai saat itu bisnis tetap di paket saat ini.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->foreignId('requested_plan_id')->nullable()->after('notes')->constrained('plans')->nullOnDelete();
            $table->string('requested_billing_cycle', 10)->nullable()->after('requested_plan_id');
            $table->timestamp('requested_at')->nullable()->after('requested_billing_cycle');
        });
    }

    public function down(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('requested_plan_id');
            $table->dropColumn(['requested_billing_cycle', 'requested_at']);
        });
    }
};
