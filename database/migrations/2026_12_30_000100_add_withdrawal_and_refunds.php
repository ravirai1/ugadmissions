<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Seat withdrawal by the candidate (or by the admin on a written request), and a refund register on payments. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('seat_offers', function (Blueprint $table) {
            $table->timestamp('withdrawn_at')->nullable()->after('responded_ip');
            $table->string('withdrawal_reason', 500)->nullable()->after('withdrawn_at');
            $table->string('withdrawn_ip', 45)->nullable()->after('withdrawal_reason');
            $table->foreignId('withdrawn_by')->nullable()->after('withdrawn_ip')->constrained('admins')->nullOnDelete(); // null = by the candidate
        });
        Schema::table('payments', function (Blueprint $table) {
            $table->string('refund_status', 12)->nullable()->index(); // initiated | refunded
            $table->decimal('refund_amount', 10, 2)->nullable();
            $table->string('refund_ref', 100)->nullable();
            $table->string('refund_remarks', 500)->nullable();
            $table->timestamp('refund_initiated_at')->nullable();
            $table->timestamp('refunded_at')->nullable();
            $table->foreignId('refund_by')->nullable()->constrained('admins')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('seat_offers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('withdrawn_by');
            $table->dropColumn(['withdrawn_at', 'withdrawal_reason', 'withdrawn_ip']);
        });
        Schema::table('payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('refund_by');
            $table->dropIndex(['refund_status']);
            $table->dropColumn(['refund_status', 'refund_amount', 'refund_ref', 'refund_remarks', 'refund_initiated_at', 'refunded_at']);
        });
    }
};
