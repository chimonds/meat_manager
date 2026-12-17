<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Whether a price list is for retail or wholesale. Lists saved before there was a choice are retail.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('price_lists', function (Blueprint $t) {
            $t->string('kind', 10)->default('retail');
        });
    }

    public function down(): void
    {
        Schema::table('price_lists', function (Blueprint $t) {
            $t->dropColumn('kind');
        });
    }
};
