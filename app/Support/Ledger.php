<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Stock in each cold room, what each customer owes, and the price a customer
 * pays: the same sums the Butchery log page works out in the browser
 * (stockOf, balances, priceFor), done on the server for the Android app.
 */
class Ledger
{
    /** Items sold, as the page names them. */
    public const ITEMS = ['Carcass', 'Head', 'Skin', 'Tripe', 'Other'];

    /** Items whose stock is tracked in cold rooms. */
    public const STOCKED = ['Carcass', 'Tripe', 'Head'];

    /** Price list fields → price_lists columns. */
    private const PRICE_COLUMNS = ['Carcass' => 'carcass', 'Head' => 'head', 'Skin' => 'skin', 'Tripe' => 'tripe', 'Other' => 'other'];

    /**
     * Stock of one item in one cold room, or null for items that are not tracked (Skin, Other).
     */
    public function stock(string $item, string $coldRoomId): ?float
    {
        if (! in_array($item, self::STOCKED, true)) {
            return null;
        }

        return $this->stockByRoom([$coldRoomId])[$coldRoomId][$item];
    }

    /**
     * Stock of each tracked item per cold room.
     *
     * @param  list<string>|null  $coldRoomIds  null for every cold room
     * @return array<string, array{Carcass: float, Tripe: float, Head: float}>
     */
    public function stockByRoom(?array $coldRoomIds = null): array
    {
        $rooms = DB::table('cold_rooms')
            ->when($coldRoomIds !== null, fn ($q) => $q->whereIn('id', $coldRoomIds))
            ->get()->keyBy('id');
        $ids = $coldRoomIds ?? $rooms->keys()->all();

        $slaughtered = DB::table('slaughters')->where('condemned', false)->whereIn('cold_room_id', $ids)
            ->groupBy('cold_room_id')
            ->selectRaw('cold_room_id, SUM(carcass_kg) AS carcass, SUM(tripe_kg) AS tripe, COUNT(*) AS heads')
            ->get()->keyBy('cold_room_id');
        $adjusted = $this->sumBy('stock_adjustments', 'cold_room_id', $ids);
        $transferredIn = $this->sumBy('stock_transfers', 'to_cold_room_id', $ids);
        $transferredOut = $this->sumBy('stock_transfers', 'from_cold_room_id', $ids);
        $sold = $this->sumBy('sales', 'cold_room_id', $ids);

        $out = [];
        foreach ($ids as $id) {
            $room = $rooms[$id] ?? null;
            $s = $slaughtered[$id] ?? null;
            $moves = fn (string $item): float => ($adjusted[$id][$item] ?? 0) + ($transferredIn[$id][$item] ?? 0)
                - ($transferredOut[$id][$item] ?? 0) - ($sold[$id][$item] ?? 0);
            $out[$id] = [
                'Carcass' => round((float) ($s->carcass ?? 0) + (float) ($room->opening_carcass_kg ?? 0) + $moves('Carcass'), 3),
                'Tripe' => round((float) ($s->tripe ?? 0) + (float) ($room->opening_tripe_kg ?? 0) + $moves('Tripe'), 3),
                'Head' => round((float) ($s->heads ?? 0) + (float) ($room->opening_heads ?? 0) + $moves('Head'), 3),
            ];
        }

        return $out;
    }

    /**
     * Sum of qty per (room column, item).
     *
     * @param  list<string>  $ids
     * @return array<string, array<string, float>>
     */
    private function sumBy(string $table, string $roomColumn, array $ids): array
    {
        $out = [];
        $rows = DB::table($table)->whereIn($roomColumn, $ids)
            ->groupBy($roomColumn, 'item')
            ->selectRaw("{$roomColumn} AS room, item, SUM(qty) AS qty")
            ->get();
        foreach ($rows as $r) {
            $out[$r->room][$r->item] = (float) $r->qty;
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
     * Price of each item for a customer's price list (or the walk-in list when $priceListId is empty).
     *
     * @return array<string, float|null>
     */
    public function prices(?string $priceListId): array
    {
        $list = DB::table('price_lists')->where('id', $priceListId ?: $this->walkInPriceListId())->first();
        $out = [];
        foreach (self::PRICE_COLUMNS as $item => $column) {
            $out[$item] = $list && $list->{$column} !== null ? (float) $list->{$column} : null;
        }

        return $out;
    }
}
