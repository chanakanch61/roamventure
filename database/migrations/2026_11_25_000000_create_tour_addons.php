<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Optional extras a customer may tick when booking a private package (Thai-speaking guide, Thai-speaking
     * driver). Their prices live on each rate row in departures.private_rates (see App\Support\TourAddons), so
     * they follow that row's service level and group-size range. A booking keeps what was chosen, at the price
     * of that moment, in booking_addons; addons_total is already part of bookings.total_price, so invoices,
     * deposits and receipts need no change.
     */
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->decimal('addons_total', 14, 2)->default(0)->after('supplement_total');
        });
        Schema::create('booking_addons', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('booking_id')->index();
            $table->string('addon_type', 30);
            $table->string('label', 120);
            $table->string('pricing', 10);
            $table->unsignedSmallInteger('tier_min');
            $table->unsignedSmallInteger('tier_max');
            $table->decimal('qty', 10, 2);
            $table->string('unit', 30);
            $table->decimal('price', 12, 2);
            $table->decimal('amount', 14, 2);
            $table->text('details')->nullable();
            $table->dateTime('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_addons');
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn('addons_total');
        });
    }
};
