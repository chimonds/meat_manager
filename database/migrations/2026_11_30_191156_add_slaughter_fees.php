<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Slaughter fees: each slaughtered animal owes the slaughter owner, the slaughter guy and the vet
 * a fixed fee that depends on the animal type. Fees are paid to the providers in batches.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('animal_types', function (Blueprint $t) {
            $t->decimal('fee_owner', 14, 2)->default(0);
            $t->decimal('fee_slaughter', 14, 2)->default(0);
            $t->decimal('fee_vet', 14, 2)->default(0);
        });

        // People and businesses paid for slaughter work; role is owner, slaughter or vet.
        Schema::create('service_providers', function (Blueprint $t) {
            $t->string('id', 40)->primary();
            $t->string('name', 120);
            $t->string('role', 20)->index();
            $t->string('phone', 40)->nullable();
            $t->boolean('active')->default(true);
            $t->unsignedBigInteger('at')->default(0);
        });

        // Who did the work for each slaughter (empty on records from before slaughter fees).
        Schema::table('slaughters', function (Blueprint $t) {
            $t->string('owner_id', 40)->nullable();
            $t->string('slaughterer_id', 40)->nullable();
            $t->string('vet_id', 40)->nullable();
        });

        Schema::create('fee_payments', function (Blueprint $t) {
            $t->string('id', 40)->primary();
            $t->string('provider_id', 40)->nullable()->index();
            $t->date('date')->index();
            $t->decimal('amount', 14, 2)->default(0);
            $t->string('method', 30)->nullable();
            $t->string('note', 255)->nullable();
            $t->string('entered_by', 120)->nullable();
            $t->unsignedBigInteger('at')->default(0);
        });

        // One fee per slaughter and kind, at the rate on the day of slaughter.
        Schema::create('slaughter_fees', function (Blueprint $t) {
            $t->string('id', 40)->primary();
            $t->string('slaughter_id', 40)->index();
            $t->date('date')->index();
            $t->string('animal', 40)->default('goat');
            $t->string('kind', 20);
            $t->string('provider_id', 40)->nullable()->index();
            $t->decimal('amount', 14, 2)->default(0);
            $t->string('payment_id', 40)->nullable()->index();
            $t->string('entered_by', 120)->nullable();
            $t->unsignedBigInteger('at')->default(0);
            $t->unique(['slaughter_id', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('slaughter_fees');
        Schema::dropIfExists('fee_payments');
        Schema::table('slaughters', function (Blueprint $t) {
            $t->dropColumn(['owner_id', 'slaughterer_id', 'vet_id']);
        });
        Schema::dropIfExists('service_providers');
        Schema::table('animal_types', function (Blueprint $t) {
            $t->dropColumn(['fee_owner', 'fee_slaughter', 'fee_vet']);
        });
    }
};
