<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Price lists a role may sell with (a list of price list ids; none until an administrator
 * ticks them), and the price list each sale was priced from.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('roles', function (Blueprint $t) {
            $t->json('price_lists')->nullable();
        });
        Schema::table('sales', function (Blueprint $t) {
            $t->string('price_list_id', 40)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('roles', function (Blueprint $t) {
            $t->dropColumn('price_lists');
        });
        Schema::table('sales', function (Blueprint $t) {
            $t->dropColumn('price_list_id');
        });
    }
};
