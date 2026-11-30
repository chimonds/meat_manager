<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Animal types (goat, sheep, cow, ...). Each delivery is of one animal type, and stock,
 * prices and costs are kept per animal type. Everything recorded before this is goat.
 */
return new class extends Migration
{
    /** Tables whose records belong to an animal type. */
    private const TABLES = ['lots', 'slaughters', 'sales', 'stock_adjustments', 'stock_transfers'];

    private const PRICE_COLUMNS = ['Carcass' => 'carcass', 'Head' => 'head', 'Skin' => 'skin', 'Tripe' => 'tripe', 'Other' => 'other'];

    public function up(): void
    {
        Schema::create('animal_types', function (Blueprint $t) {
            $t->string('id', 40)->primary();
            $t->string('name', 60);
            $t->decimal('carcass_pct', 5, 2)->default(60);
            $t->decimal('tripe_max_kg', 8, 3)->nullable();
            $t->decimal('yield_low', 5, 2)->default(45);
            $t->decimal('yield_high', 5, 2)->default(60);
            $t->decimal('alloc_carcass', 5, 2)->default(100);
            $t->decimal('alloc_tripe', 5, 2)->default(0);
            $t->decimal('alloc_head', 5, 2)->default(0);
            $t->unsignedBigInteger('at')->default(0);
        });

        // The goat cost split used so far becomes every type's starting split.
        $split = json_decode(DB::table('settings')->where('id', 'costalloc')->value('value') ?? 'null', true);
        $alloc = is_array($split) && isset($split['c'])
            ? ['alloc_carcass' => (float) $split['c'], 'alloc_tripe' => (float) ($split['t'] ?? 0), 'alloc_head' => (float) ($split['h'] ?? 0)]
            : ['alloc_carcass' => 100, 'alloc_tripe' => 0, 'alloc_head' => 0];
        $now = (int) floor(microtime(true) * 1000);
        DB::table('animal_types')->insert([
            ['id' => 'goat', 'name' => 'Goat', 'carcass_pct' => 60, 'tripe_max_kg' => 6, 'yield_low' => 45, 'yield_high' => 60, 'at' => $now] + $alloc,
            ['id' => 'sheep', 'name' => 'Sheep', 'carcass_pct' => 60, 'tripe_max_kg' => 8, 'yield_low' => 40, 'yield_high' => 55, 'at' => $now + 1] + $alloc,
            ['id' => 'cow', 'name' => 'Cow', 'carcass_pct' => 65, 'tripe_max_kg' => 40, 'yield_low' => 48, 'yield_high' => 62, 'at' => $now + 2] + $alloc,
        ]);

        foreach (self::TABLES as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->string('animal', 40)->default('goat')->index();
            });
        }

        // Price lists: one price per item becomes one price per animal type and item.
        Schema::table('price_lists', function (Blueprint $t) {
            $t->json('prices')->nullable();
        });
        foreach (DB::table('price_lists')->get() as $list) {
            $goat = [];
            foreach (self::PRICE_COLUMNS as $item => $column) {
                if ($list->{$column} !== null) {
                    $goat[$item] = (float) $list->{$column};
                }
            }
            DB::table('price_lists')->where('id', $list->id)->update(['prices' => json_encode($goat ? ['goat' => $goat] : (object) [])]);
        }
        Schema::table('price_lists', function (Blueprint $t) {
            $t->dropColumn(array_values(self::PRICE_COLUMNS));
        });
    }

    public function down(): void
    {
        Schema::table('price_lists', function (Blueprint $t) {
            foreach (self::PRICE_COLUMNS as $column) {
                $t->decimal($column, 14, 2)->nullable();
            }
        });
        foreach (DB::table('price_lists')->get() as $list) {
            $goat = json_decode($list->prices ?? 'null', true)['goat'] ?? [];
            $row = [];
            foreach (self::PRICE_COLUMNS as $item => $column) {
                $row[$column] = $goat[$item] ?? null;
            }
            DB::table('price_lists')->where('id', $list->id)->update($row);
        }
        Schema::table('price_lists', function (Blueprint $t) {
            $t->dropColumn('prices');
        });
        foreach (self::TABLES as $table) {
            Schema::table($table, function (Blueprint $t) use ($table) {
                $t->dropIndex($table.'_animal_index');
                $t->dropColumn('animal');
            });
        }
        Schema::dropIfExists('animal_types');
    }
};
