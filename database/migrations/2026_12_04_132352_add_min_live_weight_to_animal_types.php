<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The lightest live weight at which an animal of a type may be slaughtered.
 * Empty means no minimum, which is how every existing animal type starts.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('animal_types', function (Blueprint $t) {
            $t->decimal('min_live_kg', 8, 3)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('animal_types', function (Blueprint $t) {
            $t->dropColumn('min_live_kg');
        });
    }
};
