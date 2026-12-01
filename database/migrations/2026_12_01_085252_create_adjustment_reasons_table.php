<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The reasons offered when stock in a cold room is adjusted, changed by an administrator on the
 * Settings page. direction: out (removing stock), in (adding stock) or both. The chosen reason's
 * name is saved as text on the adjustment, so changing or removing a reason leaves old ones as they were.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('adjustment_reasons', function (Blueprint $t) {
            $t->string('id', 40)->primary();
            $t->string('name', 80);
            $t->string('direction', 10)->default('both');
            $t->boolean('needs_detail')->default(false);
            $t->integer('position')->default(0);
            $t->unsignedBigInteger('at')->default(0);
        });

        // The reasons the form offered until now.
        $now = (int) round(microtime(true) * 1000);
        DB::table('adjustment_reasons')->insert([
            ['id' => 'waste', 'name' => 'Waste', 'direction' => 'out', 'needs_detail' => false, 'position' => 1, 'at' => $now],
            ['id' => 'takehome', 'name' => 'Take home', 'direction' => 'out', 'needs_detail' => false, 'position' => 2, 'at' => $now + 1],
            ['id' => 'correction', 'name' => 'Count correction', 'direction' => 'both', 'needs_detail' => false, 'position' => 3, 'at' => $now + 2],
            ['id' => 'found', 'name' => 'Found stock', 'direction' => 'in', 'needs_detail' => false, 'position' => 4, 'at' => $now + 3],
            ['id' => 'other', 'name' => 'Other', 'direction' => 'both', 'needs_detail' => true, 'position' => 5, 'at' => $now + 4],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('adjustment_reasons');
    }
};
