<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Stock in each cold room (per animal type), what each customer owes, and the
 * price a customer pays: the same sums the Butchery log page works out in the
 * browser (stockOf, balances, priceFor), done on the server for the Android app.
 */
class Ledger
{
    /** Items sold, as the page names them. */
    public const ITEMS = ['Carcass', 'Head', 'Skin', 'Tripe', 'Other'];

    /** Skins are kept from this day: animals slaughtered before it add no skin to the cold room. */
    public const SKINS_FROM = '2026-12-08';

    /** Items whose stock is tracked in cold rooms. */
    public const STOCKED = ['Carcass', 'Tripe', 'Head', 'Skin'];

    /**
     * Stock of one item of one animal type in one cold room, or null for items that are not tracked (Other).
     */
    public function stock(string $animal, string $item, string $coldRoomId): ?float
    {
        if (! in_array($item, self::STOCKED, true)) {
            return null;
        }

        return $this->stockByRoom([$coldRoomId])[$coldRoomId][$animal][$item] ?? 0.0;
    }

    /**
     * Stock of each tracked item per cold room and animal type. Opening stock entered on a
     * cold room dates from before animal types, so it counts as goat. Each animal slaughtered
     * and not condemned adds one head, and one skin when slaughtered on or after SKINS_FROM.
     *
     * @param  list<string>|null  $coldRoomIds  null for every cold room
     * @return array<string, array<string, array{Carcass: float, Tripe: float, Head: float, Skin: float}>>
     */
    public function stockByRoom(?array $coldRoomIds = null): array
    {
        $rooms = DB::table('cold_rooms')
            ->when($coldRoomIds !== null, fn ($q) => $q->whereIn('id', $coldRoomIds))
            ->get()->keyBy('id');
        $ids = $coldRoomIds ?? $rooms->keys()->all();

        $out = [];
        $add = function (string $room, string $animal, string $item, float $qty) use (&$out) {
            $out[$room][$animal] ??= ['Carcass' => 0.0, 'Tripe' => 0.0, 'Head' => 0.0, 'Skin' => 0.0];
            $out[$room][$animal][$item] += $qty;
        };
        foreach ($ids as $id) {
            $room = $rooms[$id] ?? null;
            $out[$id] = [];
            if ($room) {
                $add($id, Collections::DEFAULT_ANIMAL, 'Carcass', (float) $room->opening_carcass_kg);
                $add($id, Collections::DEFAULT_ANIMAL, 'Tripe', (float) $room->opening_tripe_kg);
                $add($id, Collections::DEFAULT_ANIMAL, 'Head', (float) $room->opening_heads);
                $add($id, Collections::DEFAULT_ANIMAL, 'Skin', (float) $room->opening_skins);
            }
        }

        $slaughtered = DB::table('slaughters')->where('condemned', false)->whereIn('cold_room_id', $ids)
            ->groupBy('cold_room_id', 'animal')
            ->selectRaw('cold_room_id, animal, SUM(carcass_kg) AS carcass, SUM(tripe_kg) AS tripe, COUNT(*) AS heads, SUM(CASE WHEN date >= ? THEN 1 ELSE 0 END) AS skins', [self::SKINS_FROM])
            ->get();
        foreach ($slaughtered as $s) {
            $add($s->cold_room_id, $s->animal, 'Carcass', (float) $s->carcass);
            $add($s->cold_room_id, $s->animal, 'Tripe', (float) $s->tripe);
            $add($s->cold_room_id, $s->animal, 'Head', (float) $s->heads);
            $add($s->cold_room_id, $s->animal, 'Skin', (float) $s->skins);
        }
        foreach ([['stock_adjustments', 'cold_room_id', 1], ['stock_transfers', 'to_cold_room_id', 1], ['stock_transfers', 'from_cold_room_id', -1], ['sales', 'cold_room_id', -1]] as [$table, $roomColumn, $sign]) {
            $rows = DB::table($table)->whereIn($roomColumn, $ids)->whereIn('item', self::STOCKED)
                ->groupBy($roomColumn, 'animal', 'item')
                ->selectRaw("{$roomColumn} AS room, animal, item, SUM(qty) AS qty")
                ->get();
            foreach ($rows as $r) {
                $add($r->room, $r->animal, $r->item, $sign * (float) $r->qty);
            }
        }

        foreach ($out as &$animals) {
            foreach ($animals as &$items) {
                $items = array_map(fn ($v) => round($v, 3), $items);
            }
        }

        return $out;
    }

    /**
     * What each customer owes (negative when they have paid ahead).
     * Adjustments whose sale was removed do not count, as on the page.
     *
     * @param  list<string>|null  $customerIds  null for every customer
     * @return array<string, float>
     */
    public function balances(?array $customerIds = null): array
    {
        $only = fn ($q, string $col) => $q->when($customerIds !== null, fn ($w) => $w->whereIn($col, $customerIds));

        $owed = $only(DB::table('customers'), 'id')->pluck('opening_balance', 'id')->map(fn ($v) => (float) $v)->all();
        $sales = $only(DB::table('sales'), 'customer_id')->groupBy('customer_id')
            ->selectRaw('customer_id, SUM(total) AS total, SUM(paid) AS paid')->get();
        foreach ($sales as $s) {
            if (isset($owed[$s->customer_id])) {
                $owed[$s->customer_id] += (float) $s->total - (float) $s->paid;
            }
        }
        $payments = $only(DB::table('payments'), 'customer_id')->groupBy('customer_id')
            ->selectRaw('customer_id, SUM(amount) AS amount')->get();
        foreach ($payments as $p) {
            if (isset($owed[$p->customer_id])) {
                $owed[$p->customer_id] -= (float) $p->amount;
            }
        }
        $adjustments = $only(DB::table('sale_adjustments')->join('sales', 'sales.id', '=', 'sale_adjustments.sale_id'), 'sale_adjustments.customer_id')
            ->groupBy('sale_adjustments.customer_id')
            ->selectRaw("sale_adjustments.customer_id AS customer_id, SUM(CASE WHEN sale_adjustments.type = 'debit' THEN sale_adjustments.amount ELSE -sale_adjustments.amount END) AS net")
            ->get();
        foreach ($adjustments as $a) {
            if (isset($owed[$a->customer_id])) {
                $owed[$a->customer_id] += (float) $a->net;
            }
        }

        return array_map(fn ($v) => round($v, 2), $owed);
    }

    public function balance(string $customerId): float
    {
        return $this->balances([$customerId])[$customerId] ?? 0.0;
    }

    /** The walk-in customers' price list id, if one is set. */
    public function walkInPriceListId(): ?string
    {
        $setting = json_decode(DB::table('settings')->where('id', 'walkin')->value('value') ?? 'null', true);
        $id = is_array($setting) ? (string) ($setting['pl'] ?? '') : '';

        return $id !== '' ? $id : null;
    }

    /**
     * Price of each item for each animal type, from a customer's price list
     * (or the walk-in list when $priceListId is empty). Null where no price is set.
     *
     * @return array<string, array<string, float|null>>
     */
    public function prices(?string $priceListId): array
    {
        $json = DB::table('price_lists')->where('id', $priceListId ?: $this->walkInPriceListId())->value('prices');
        $set = json_decode($json ?? 'null', true);
        $out = [];
        foreach ($this->animalIds() as $animal) {
            foreach (self::ITEMS as $item) {
                $v = is_array($set) ? ($set[$animal][$item] ?? null) : null;
                $out[$animal][$item] = is_numeric($v) ? (float) $v : null;
            }
        }

        return $out;
    }

    public function price(?string $priceListId, string $animal, string $item): ?float
    {
        return $this->prices($priceListId)[$animal][$item] ?? null;
    }

    /** @return list<string> */
    public function animalIds(): array
    {
        return DB::table('animal_types')->orderBy('at')->pluck('id')->all();
    }
}
