<?php

namespace App\Support;

/**
 * Maps each record type the Butchery log screens use (a "collection", named as
 * the original single-page app named it) to its MariaDB table, and each field
 * the screens read and write to a column and a type.
 *
 * Field types:
 *  str   text; empty is stored as NULL and read back as ''
 *  strn  text; NULL is read back as null
 *  num   number, never null (0 when missing)
 *  numn  number that may be null (for example "no credit limit")
 *  int   whole number
 *  bool  true / false
 *  json  list or object stored as JSON
 *  date  calendar date (YYYY-MM-DD)
 *  ts    time in milliseconds since 1970 (the screens' "at" field)
 *
 * A field may give a third element: the value stored when the field is missing or empty.
 */
class Collections
{
    /** Which page (section) of the app a collection belongs to, for role checks. */
    public const SECTION = [
        'lots' => 'recv',
        'slaughters' => 'slau',
        'goatclaims' => 'slau',
        'suppliers' => 'sups',
        'customers' => 'custsec',
        'sales' => 'sales',
        'adjustments' => 'sales',
        'payments' => 'paysec',
        'pricelists' => 'prices',
        'settings' => 'pnl',
        'reps' => 'repsec',
        'coldrooms' => 'cold',
        'stockadj' => 'cold',
        'adjreasons' => 'cold',
        'transfers' => 'cold',
        'expcats' => 'expcat',
        'expenses' => 'exps',
        'checkitems' => 'chk',
        'checkdone' => 'chk',
        'roles' => null,
        'animals' => null,
        'providers' => 'exps',
        'slfees' => 'exps',
        'feepays' => 'exps',
    ];

    /** Written only by the app itself (slaughter fees and their payments), never directly by a page. */
    public const APP_ONLY = ['slfees', 'feepays'];

    /** Animal type of records saved before there were animal types, and of records that name none. */
    public const DEFAULT_ANIMAL = 'goat';

    /** Only administrators may change these. */
    public const ADMIN_ONLY = ['pricelists', 'settings', 'roles', 'animals', 'adjreasons'];

    /**
     * Text fields that only take one of a few values, by "collection.field".
     *
     * @var array<string, list<string>>
     */
    public const CHOICES = [
        'pricelists.kind' => ['retail', 'wholesale'],
    ];

    /** People with "view and add" on the page may also change or remove these, without the "edit and remove" right. */
    public const ADD_MAY_CHANGE = ['checkdone', 'goatclaims'];

    public const MAP = [
        'lots' => ['table' => 'lots', 'fields' => [
            'date' => ['date', 'date'],
            'code' => ['code', 'str'],
            'animal' => ['animal', 'str', self::DEFAULT_ANIMAL],
            'supplier' => ['supplier', 'str'],
            'count' => ['goat_count', 'int'],
            'liveKg' => ['live_kg', 'num'],
            'cost' => ['cost', 'num'],
            'weights' => ['weights', 'json'],
            'tags' => ['tags', 'json'],
            'genders' => ['genders', 'json'],
            'conds' => ['conditions', 'json'],
            'by' => ['entered_by', 'str'],
            'at' => ['at', 'ts'],
        ]],
        'slaughters' => ['table' => 'slaughters', 'fields' => [
            'date' => ['date', 'date'],
            'lot' => ['lot_id', 'str'],
            'idx' => ['goat_index', 'int'],
            'animal' => ['animal', 'str', self::DEFAULT_ANIMAL],
            'tag' => ['tag', 'str'],
            'liveKg' => ['live_kg', 'num'],
            'carcassKg' => ['carcass_kg', 'num'],
            'tripeKg' => ['tripe_kg', 'num'],
            'condemned' => ['condemned', 'bool'],
            'cr' => ['cold_room_id', 'str'],
            // Service providers who did the work (see SlaughterFees).
            'owner' => ['owner_id', 'str'],
            'slaughterer' => ['slaughterer_id', 'str'],
            'vet' => ['vet_id', 'str'],
            'by' => ['entered_by', 'str'],
            'at' => ['at', 'ts'],
        ]],
        'goatclaims' => ['table' => 'goat_claims', 'fields' => [
            'claimed' => ['claimed', 'bool'],
            'by' => ['entered_by', 'str'],
            'at' => ['at', 'ts'],
        ]],
        'suppliers' => ['table' => 'suppliers', 'fields' => [
            'name' => ['name', 'str'],
            'at' => ['at', 'ts'],
        ]],
        'customers' => ['table' => 'customers', 'fields' => [
            'name' => ['name', 'str'],
            'phone' => ['phone', 'str'],
            'ob' => ['opening_balance', 'numn'],
            'climit' => ['credit_limit', 'numn'],
            'rep' => ['sales_rep_id', 'str'],
            'pl' => ['price_list_id', 'str'],
            // Switched off: no new sales to this customer, though they can still pay.
            'active' => ['active', 'bool', true],
            'at' => ['at', 'ts'],
        ]],
        'sales' => ['table' => 'sales', 'fields' => [
            'date' => ['date', 'date'],
            'cust' => ['customer_id', 'str'],
            'rep' => ['sales_rep_id', 'str'],
            'cr' => ['cold_room_id', 'str'],
            'item' => ['item', 'str'],
            'qty' => ['qty', 'num'],
            'unit' => ['unit', 'str'],
            'animal' => ['animal', 'str', self::DEFAULT_ANIMAL],
            'price' => ['price', 'num'],
            // The price list the price came from; empty for animals sold alive and for sales from before.
            'pl' => ['price_list_id', 'str'],
            'total' => ['total', 'num'],
            'paid' => ['paid', 'num'],
            // Item "Live": animals sold alive, without slaughter. The delivery and the positions of its animals.
            'lot' => ['lot_id', 'str'],
            'idxs' => ['animals', 'json'],
            'by' => ['entered_by', 'str'],
            'at' => ['at', 'ts'],
        ]],
        'adjustments' => ['table' => 'sale_adjustments', 'fields' => [
            'sale' => ['sale_id', 'str'],
            'cust' => ['customer_id', 'str'],
            'rep' => ['sales_rep_id', 'str'],
            'date' => ['date', 'date'],
            'type' => ['type', 'str'],
            'amount' => ['amount', 'num'],
            'reason' => ['reason', 'str'],
            'by' => ['entered_by', 'str'],
            'at' => ['at', 'ts'],
        ]],
        'payments' => ['table' => 'payments', 'fields' => [
            'date' => ['date', 'date'],
            'cust' => ['customer_id', 'str'],
            'amount' => ['amount', 'num'],
            'method' => ['method', 'str'],
            'note' => ['note', 'str'],
            'by' => ['entered_by', 'str'],
            'at' => ['at', 'ts'],
        ]],
        'pricelists' => ['table' => 'price_lists', 'fields' => [
            'name' => ['name', 'str'],
            // {animal type id: {Carcass: price, Head: ..., Skin: ..., Tripe: ..., Other: ...}}
            'prices' => ['prices', 'json'],
            // retail or wholesale (see CHOICES)
            'kind' => ['kind', 'str', 'retail'],
            'at' => ['at', 'ts'],
        ]],
        // Settings are a handful of named documents (costalloc, walkin, roledefault): stored whole as JSON.
        'settings' => ['table' => 'settings', 'kv' => true, 'fields' => []],
        'reps' => ['table' => 'sales_reps', 'fields' => [
            'name' => ['name', 'str'],
            'cr' => ['cold_room_id', 'str'],
            'at' => ['at', 'ts'],
        ]],
        'coldrooms' => ['table' => 'cold_rooms', 'fields' => [
            'name' => ['name', 'str'],
            'obC' => ['opening_carcass_kg', 'numn'],
            'obT' => ['opening_tripe_kg', 'numn'],
            'obH' => ['opening_heads', 'numn'],
            'obS' => ['opening_skins', 'numn'],
            'obCc' => ['opening_carcass_cost', 'numn'],
            'obTc' => ['opening_tripe_cost', 'numn'],
            'obHc' => ['opening_heads_cost', 'numn'],
            'obSc' => ['opening_skins_cost', 'numn'],
            'at' => ['at', 'ts'],
        ]],
        'stockadj' => ['table' => 'stock_adjustments', 'fields' => [
            'cr' => ['cold_room_id', 'str'],
            'item' => ['item', 'str'],
            'qty' => ['qty', 'num'],
            'cost' => ['cost', 'num'],
            'animal' => ['animal', 'str', self::DEFAULT_ANIMAL],
            'date' => ['date', 'date'],
            'reason' => ['reason', 'str'],
            'by' => ['entered_by', 'str'],
            'at' => ['at', 'ts'],
        ]],
        // Reasons offered when adjusting cold room stock; direction is out, in or both.
        'adjreasons' => ['table' => 'adjustment_reasons', 'fields' => [
            'name' => ['name', 'str'],
            'dir' => ['direction', 'str', 'both'],
            'detail' => ['needs_detail', 'bool'],
            'pos' => ['position', 'int'],
            'at' => ['at', 'ts'],
        ]],
        'transfers' => ['table' => 'stock_transfers', 'fields' => [
            'from' => ['from_cold_room_id', 'str'],
            'to' => ['to_cold_room_id', 'str'],
            'item' => ['item', 'str'],
            'animal' => ['animal', 'str', self::DEFAULT_ANIMAL],
            'qty' => ['qty', 'num'],
            'date' => ['date', 'date'],
            'reason' => ['reason', 'str'],
            'by' => ['entered_by', 'str'],
            'at' => ['at', 'ts'],
        ]],
        'expcats' => ['table' => 'expense_categories', 'fields' => [
            'name' => ['name', 'str'],
            'parent' => ['parent_id', 'str'],
            'group' => ['is_group', 'bool'],
            'at' => ['at', 'ts'],
        ]],
        'expenses' => ['table' => 'expenses', 'fields' => [
            'date' => ['date', 'date'],
            'cat' => ['category_id', 'str'],
            'amount' => ['amount', 'num'],
            'note' => ['note', 'str'],
            'by' => ['entered_by', 'str'],
            'at' => ['at', 'ts'],
        ]],
        'checkitems' => ['table' => 'checklist_items', 'fields' => [
            'name' => ['name', 'str'],
            'when' => ['when_slot', 'str'],
            'at' => ['at', 'ts'],
        ]],
        'checkdone' => ['table' => 'checklist_done', 'fields' => [
            'date' => ['date', 'date'],
            'item' => ['item_id', 'str'],
            'by' => ['entered_by', 'str'],
            'at' => ['at', 'ts'],
        ]],
        'providers' => ['table' => 'service_providers', 'fields' => [
            'name' => ['name', 'str'],
            'role' => ['role', 'str'],
            'phone' => ['phone', 'str'],
            'active' => ['active', 'bool'],
            'at' => ['at', 'ts'],
        ]],
        'slfees' => ['table' => 'slaughter_fees', 'fields' => [
            'slaughter' => ['slaughter_id', 'str'],
            'date' => ['date', 'date'],
            'animal' => ['animal', 'str', self::DEFAULT_ANIMAL],
            'kind' => ['kind', 'str'],
            'provider' => ['provider_id', 'str'],
            'amount' => ['amount', 'num'],
            'payment' => ['payment_id', 'str'],
            'by' => ['entered_by', 'str'],
            'at' => ['at', 'ts'],
        ]],
        'feepays' => ['table' => 'fee_payments', 'fields' => [
            'provider' => ['provider_id', 'str'],
            'date' => ['date', 'date'],
            'amount' => ['amount', 'num'],
            'method' => ['method', 'str'],
            'note' => ['note', 'str'],
            'by' => ['entered_by', 'str'],
            'at' => ['at', 'ts'],
        ]],
        'animals' => ['table' => 'animal_types', 'fields' => [
            'name' => ['name', 'str'],
            'carcassPct' => ['carcass_pct', 'num'],
            'tripeMax' => ['tripe_max_kg', 'numn'],
            'yieldLo' => ['yield_low', 'num'],
            'yieldHi' => ['yield_high', 'num'],
            // Lightest live weight that may be slaughtered; null for no minimum.
            'minLive' => ['min_live_kg', 'numn'],
            'allocC' => ['alloc_carcass', 'num'],
            'allocT' => ['alloc_tripe', 'num'],
            'allocH' => ['alloc_head', 'num'],
            'allocS' => ['alloc_skin', 'num'],
            // Slaughter fees per animal of this type.
            'feeOwner' => ['fee_owner', 'num'],
            'feeSlaughter' => ['fee_slaughter', 'num'],
            'feeVet' => ['fee_vet', 'num'],
            'at' => ['at', 'ts'],
        ]],
        'roles' => ['table' => 'roles', 'fields' => [
            'name' => ['name', 'str'],
            'perms' => ['perms', 'json'],
            'manage' => ['manage', 'bool'],
            // Ids of the price lists people with this role may sell with.
            'pls' => ['price_lists', 'json'],
            'at' => ['at', 'ts'],
        ]],
    ];

    public static function has(string $col): bool
    {
        return isset(self::MAP[$col]);
    }
}
