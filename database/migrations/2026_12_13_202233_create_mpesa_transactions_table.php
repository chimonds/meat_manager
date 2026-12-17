<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M-Pesa transactions uploaded from the "Merchant Account" sheet of an M-Pesa statement.
 * The receipt number is unique, so uploading the same statement twice adds nothing new.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mpesa_transactions', function (Blueprint $t) {
            $t->string('id', 40)->primary();
            $t->string('receipt_no', 40)->unique();
            $t->dateTime('completion_time')->nullable()->index();
            $t->string('details', 255)->nullable();
            $t->string('transaction_status', 60)->nullable();
            $t->decimal('paid_in', 14, 2)->default(0);
            $t->decimal('withdrawn', 14, 2)->default(0);
            $t->string('transaction_type', 120)->nullable();
            $t->string('entered_by', 120)->nullable();
            $t->unsignedBigInteger('at')->default(0)->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mpesa_transactions');
    }
};
