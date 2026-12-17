<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A receipt number is not unique to one row of an M-Pesa statement: the charge M-Pesa takes on a
 * payment ("Pay merchant Charge") has the same receipt number as the payment. A row is now one
 * receipt number with its amounts, so a payment and its charge are both kept, while the same row
 * uploaded again is still skipped.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mpesa_transactions', function (Blueprint $t) {
            $t->unique(['receipt_no', 'paid_in', 'withdrawn'], 'mpesa_transactions_receipt_amounts_unique');
            $t->dropUnique('mpesa_transactions_receipt_no_unique');
            $t->index('receipt_no');
        });
    }

    public function down(): void
    {
        Schema::table('mpesa_transactions', function (Blueprint $t) {
            $t->dropIndex(['receipt_no']);
            $t->dropUnique('mpesa_transactions_receipt_amounts_unique');
            $t->unique('receipt_no');
        });
    }
};
