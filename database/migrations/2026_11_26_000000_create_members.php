<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Customer accounts on the public site, separate from back-office staff (admins). Sign-up confirms the email
     * with a one-time code before the account exists (member_signups). Both roles share every
     * feature (booking history, favorites); role 'admin' also gets the multi-program copy button. Only staff
     * can grant that role, in /admin/members. Bookings keep working without an account: member_id stays null
     * for guest requests, and a member's later deletion only detaches their history.
     */
    public function up(): void
    {
        Schema::create('members', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name', 120);
            $table->string('email', 190)->unique();
            $table->string('phone', 25)->default('');
            $table->string('line_id', 100)->default('');
            $table->string('password_hash', 255);
            $table->enum('role', ['member', 'admin'])->default('member');
            $table->tinyInteger('is_active')->default(1);
            $table->dateTime('email_verified_at')->nullable();
            $table->dateTime('last_login_at')->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');
        });
        // Sign-ups waiting for the emailed one-time code. The account is created only once the code matches,
        // so members.email always belongs to whoever signed up. code_hash is an HMAC of the code; rows are
        // replaced on a new sign-up for the same email and removed once used.
        Schema::create('member_signups', function (Blueprint $table) {
            $table->increments('id');
            $table->string('email', 190)->unique();
            $table->string('name', 120);
            $table->string('phone', 25);
            $table->string('password_hash', 255);
            $table->char('code_hash', 64);
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->unsignedTinyInteger('sends')->default(1);
            $table->dateTime('expires_at');
            $table->dateTime('last_sent_at');
            $table->dateTime('created_at');
        });
        Schema::create('member_favorites', function (Blueprint $table) {
            $table->unsignedInteger('member_id');
            $table->unsignedInteger('tour_id');
            $table->dateTime('created_at');
            $table->primary(['member_id', 'tour_id']);
            $table->index('tour_id');
            $table->foreign('member_id')->references('id')->on('members')->cascadeOnDelete();
            $table->foreign('tour_id')->references('id')->on('tours')->cascadeOnDelete();
        });
        Schema::table('bookings', function (Blueprint $table) {
            $table->unsignedInteger('member_id')->nullable()->after('tour_id');
            $table->index(['member_id', 'id'], 'bookings_member');
            $table->foreign('member_id', 'bookings_member_fk')->references('id')->on('members')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropForeign('bookings_member_fk');
            $table->dropIndex('bookings_member');
            $table->dropColumn('member_id');
        });
        Schema::dropIfExists('member_favorites');
        Schema::dropIfExists('member_signups');
        Schema::dropIfExists('members');
    }
};
