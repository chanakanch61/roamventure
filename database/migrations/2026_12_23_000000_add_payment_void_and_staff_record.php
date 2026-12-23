<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Staff can now undo an approved payment ("voided": the money no longer counts and its receipt is withdrawn,
     * the row stays as history) and record a payment received outside the customer's slip flow (recorded_by).
     * payments.kind also takes "balance" next to "deposit" and "full"; it is a varchar, so no change is needed.
     */
    public function up(): void
    {
        DB::statement("ALTER TABLE payments MODIFY status ENUM('awaiting_upload','pending','approved','rejected','expired','cancelled','voided') NOT NULL");
        Schema::table('payments', function (Blueprint $table) {
            $table->unsignedInteger('recorded_by')->nullable()->after('reviewed_at');
            $table->unsignedInteger('voided_by')->nullable()->after('receipt_snapshot');
            $table->dateTime('voided_at')->nullable()->after('voided_by');
            $table->string('void_reason', 500)->nullable()->after('voided_at');
        });
    }

    public function down(): void
    {
        DB::table('payments')->where('status', 'voided')->update(['status' => 'cancelled']);
        Schema::table('payments', function (Blueprint $table) {
            $table->dropColumn(['recorded_by', 'voided_by', 'voided_at', 'void_reason']);
        });
        DB::statement("ALTER TABLE payments MODIFY status ENUM('awaiting_upload','pending','approved','rejected','expired','cancelled') NOT NULL");
    }
};
