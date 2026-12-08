<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Skins are kept in cold rooms like heads: one per animal slaughtered. A cold room
 * gets opening skins and their cost, and an animal type gets the share of its
 * purchase cost charged to the skin (0 for existing types, so their split still adds up).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cold_rooms', function (Blueprint $t) {
            $t->decimal('opening_skins', 10, 0)->nullable();
            $t->decimal('opening_skins_cost', 14, 2)->nullable();
        });
        Schema::table('animal_types', function (Blueprint $t) {
            $t->decimal('alloc_skin', 5, 2)->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('cold_rooms', function (Blueprint $t) {
            $t->dropColumn(['opening_skins', 'opening_skins_cost']);
        });
        Schema::table('animal_types', function (Blueprint $t) {
            $t->dropColumn('alloc_skin');
        });
    }
};
