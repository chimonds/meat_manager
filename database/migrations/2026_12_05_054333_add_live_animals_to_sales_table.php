<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Animals sold alive, without being slaughtered: a sale of item "Live" names the
 * delivery the animals came from and their positions in it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $t) {
            $t->string('lot_id', 40)->nullable()->index();
            $t->json('animals')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $t) {
            $t->dropIndex(['lot_id']);
            $t->dropColumn(['lot_id', 'animals']);
        });
    }
};
