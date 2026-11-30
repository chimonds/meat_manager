<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Record ids are short random strings (as in the original app), so imported records keep their ids.
        $id = fn (Blueprint $t) => $t->string('id', 40)->primary();
        $ref = fn (Blueprint $t, string $col) => $t->string($col, 40)->nullable()->index();
        $money = fn (Blueprint $t, string $col) => $t->decimal($col, 14, 2)->default(0);
        $kg = fn (Blueprint $t, string $col) => $t->decimal($col, 10, 3)->default(0);
        $stamp = function (Blueprint $t) {
            $t->string('entered_by', 120)->nullable();
            $t->unsignedBigInteger('at')->default(0)->index();
        };

        Schema::create('cold_rooms', function (Blueprint $t) use ($id) {
            $id($t);
            $t->string('name', 120);
            $t->decimal('opening_carcass_kg', 10, 3)->nullable();
            $t->decimal('opening_tripe_kg', 10, 3)->nullable();
            $t->decimal('opening_heads', 10, 0)->nullable();
            $t->decimal('opening_carcass_cost', 14, 2)->nullable();
            $t->decimal('opening_tripe_cost', 14, 2)->nullable();
            $t->decimal('opening_heads_cost', 14, 2)->nullable();
            $t->unsignedBigInteger('at')->default(0);
        });

        Schema::create('suppliers', function (Blueprint $t) use ($id) {
            $id($t);
            $t->string('name', 160);
            $t->unsignedBigInteger('at')->default(0);
        });

        Schema::create('lots', function (Blueprint $t) use ($id, $money, $kg, $stamp) {
            $id($t);
            $t->date('date')->index();
            $t->string('code', 40)->nullable();
            $t->string('supplier', 160)->nullable()->index();
            $t->unsignedInteger('goat_count')->default(0);
            $kg($t, 'live_kg');
            $money($t, 'cost');
            $t->json('weights')->nullable();
            $t->json('tags')->nullable();
            $t->json('genders')->nullable();
            $t->json('conditions')->nullable();
            $stamp($t);
        });

        Schema::create('slaughters', function (Blueprint $t) use ($id, $ref, $kg, $stamp) {
            $id($t);
            $t->date('date')->index();
            $ref($t, 'lot_id');
            $t->unsignedInteger('goat_index')->default(0);
            $t->string('tag', 60)->nullable()->index();
            $kg($t, 'live_kg');
            $kg($t, 'carcass_kg');
            $kg($t, 'tripe_kg');
            $t->boolean('condemned')->default(false);
            $ref($t, 'cold_room_id');
            $stamp($t);
        });

        Schema::create('goat_claims', function (Blueprint $t) use ($id, $stamp) {
            $id($t);
            $t->boolean('claimed')->default(false);
            $t->string('lease_holder', 120)->nullable();
            $t->unsignedBigInteger('lease_expires')->default(0);
            $stamp($t);
        });

        Schema::create('price_lists', function (Blueprint $t) use ($id) {
            $id($t);
            $t->string('name', 120);
            foreach (['carcass', 'head', 'skin', 'tripe', 'other'] as $c) {
                $t->decimal($c, 14, 2)->nullable();
            }
            $t->unsignedBigInteger('at')->default(0);
        });

        Schema::create('sales_reps', function (Blueprint $t) use ($id, $ref) {
            $id($t);
            $t->string('name', 120);
            $ref($t, 'cold_room_id');
            $t->unsignedBigInteger('at')->default(0);
        });

        Schema::create('customers', function (Blueprint $t) use ($id, $ref) {
            $id($t);
            $t->string('name', 160)->index();
            $t->string('phone', 40)->nullable();
            $t->decimal('opening_balance', 14, 2)->nullable();
            $t->decimal('credit_limit', 14, 2)->nullable();
            $ref($t, 'sales_rep_id');
            $ref($t, 'price_list_id');
            $t->unsignedBigInteger('at')->default(0);
        });

        Schema::create('sales', function (Blueprint $t) use ($id, $ref, $money, $kg, $stamp) {
            $id($t);
            $t->date('date')->index();
            $ref($t, 'customer_id');
            $ref($t, 'sales_rep_id');
            $ref($t, 'cold_room_id');
            $t->string('item', 20);
            $kg($t, 'qty');
            $t->string('unit', 10)->nullable();
            $money($t, 'price');
            $money($t, 'total');
            $money($t, 'paid');
            $stamp($t);
        });

        Schema::create('sale_adjustments', function (Blueprint $t) use ($id, $ref, $money, $stamp) {
            $id($t);
            $ref($t, 'sale_id');
            $ref($t, 'customer_id');
            $ref($t, 'sales_rep_id');
            $t->date('date')->index();
            $t->string('type', 10);
            $money($t, 'amount');
            $t->string('reason', 255)->nullable();
            $stamp($t);
        });

        Schema::create('payments', function (Blueprint $t) use ($id, $ref, $money, $stamp) {
            $id($t);
            $t->date('date')->index();
            $ref($t, 'customer_id');
            $money($t, 'amount');
            $t->string('method', 30)->nullable();
            $t->string('note', 255)->nullable();
            $stamp($t);
        });

        Schema::create('stock_adjustments', function (Blueprint $t) use ($id, $ref, $money, $kg, $stamp) {
            $id($t);
            $ref($t, 'cold_room_id');
            $t->string('item', 20);
            $kg($t, 'qty'); // negative = stock taken out
            $money($t, 'cost');
            $t->date('date')->index();
            $t->string('reason', 255)->nullable();
            $stamp($t);
        });

        Schema::create('stock_transfers', function (Blueprint $t) use ($id, $ref, $kg, $stamp) {
            $id($t);
            $ref($t, 'from_cold_room_id');
            $ref($t, 'to_cold_room_id');
            $t->string('item', 20);
            $kg($t, 'qty');
            $t->date('date')->index();
            $t->string('reason', 255)->nullable();
            $stamp($t);
        });

        Schema::create('expense_categories', function (Blueprint $t) use ($id, $ref) {
            $id($t);
            $t->string('name', 120);
            $ref($t, 'parent_id');
            $t->boolean('is_group')->default(false);
            $t->unsignedBigInteger('at')->default(0);
        });

        Schema::create('expenses', function (Blueprint $t) use ($id, $ref, $money, $stamp) {
            $id($t);
            $t->date('date')->index();
            $ref($t, 'category_id');
            $money($t, 'amount');
            $t->string('note', 255)->nullable();
            $stamp($t);
        });

        Schema::create('checklist_items', function (Blueprint $t) use ($id) {
            $id($t);
            $t->string('name', 255);
            $t->string('when_slot', 30)->nullable();
            $t->unsignedBigInteger('at')->default(0);
        });

        Schema::create('checklist_done', function (Blueprint $t) use ($id, $ref, $stamp) {
            $id($t); // "<date>_<item id>"
            $t->date('date')->index();
            $ref($t, 'item_id');
            $stamp($t);
        });

        Schema::create('roles', function (Blueprint $t) use ($id) {
            $id($t);
            $t->string('name', 120);
            $t->json('perms')->nullable();
            $t->boolean('manage')->default(false);
            $t->unsignedBigInteger('at')->default(0);
        });

        Schema::create('settings', function (Blueprint $t) use ($id) {
            $id($t);
            $t->json('value')->nullable();
        });

        // Bumped on every change, so open screens know which lists to reload.
        Schema::create('collection_versions', function (Blueprint $t) {
            $t->string('name', 40)->primary();
            $t->unsignedBigInteger('version')->default(0);
        });

        Schema::table('users', function (Blueprint $t) {
            $t->boolean('is_admin')->default(false)->after('password');
            $t->string('role', 40)->nullable()->after('is_admin');
            $t->unsignedBigInteger('role_at')->nullable()->after('role');
            $t->unsignedBigInteger('last_seen_at')->nullable()->after('role_at');
            $t->boolean('active')->default(true)->after('last_seen_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->dropColumn(['is_admin', 'role', 'role_at', 'last_seen_at', 'active']);
        });
        foreach (['collection_versions', 'settings', 'roles', 'checklist_done', 'checklist_items', 'expenses',
            'expense_categories', 'stock_transfers', 'stock_adjustments', 'payments', 'sale_adjustments', 'sales',
            'customers', 'sales_reps', 'price_lists', 'goat_claims', 'slaughters', 'lots', 'suppliers', 'cold_rooms'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
