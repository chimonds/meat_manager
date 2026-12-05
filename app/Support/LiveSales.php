<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Animals sold alive, without being slaughtered. Such a sale has item "Live" and names
 * the delivery the animals came from (lot_id) and their positions in it (animals).
 * A sold animal is no longer waiting: it cannot be slaughtered or removed from its delivery.
 */
class LiveSales
{
    /** The sale item of animals sold alive. */
    public const ITEM = 'Live';

    /**
     * Animals sold alive from each of the given deliveries, with the date of their sale.
     *
     * @param  list<string>  $lotIds
     * @return array<string, array<int, string>> delivery id => [position => sale date]
     */
    public function soldFrom(array $lotIds): array
    {
        $out = [];
        $sales = DB::table('sales')->where('item', self::ITEM)->whereIn('lot_id', $lotIds)->get(['lot_id', 'animals', 'date']);
        foreach ($sales as $sale) {
            foreach ($this->positions($sale->animals) as $i) {
                $out[$sale->lot_id][$i] = substr((string) $sale->date, 0, 10);
            }
        }

        return $out;
    }

    /**
     * Animals of one delivery sold alive.
     *
     * @return array<int, string> position => sale date
     */
    public function soldFromLot(string $lotId): array
    {
        return $this->soldFrom([$lotId])[$lotId] ?? [];
    }

    public function isSold(string $lotId, int $position): bool
    {
        return array_key_exists($position, $this->soldFromLot($lotId));
    }

    /**
     * Moves sold animals with their new positions after a delivery's animals were renumbered.
     *
     * @param  array<int, int>  $newPositions  old position => new position
     */
    public function renumber(string $lotId, array $newPositions): void
    {
        foreach (DB::table('sales')->where('item', self::ITEM)->where('lot_id', $lotId)->get(['id', 'animals']) as $sale) {
            $old = $this->positions($sale->animals);
            $new = array_map(fn (int $i) => $newPositions[$i] ?? $i, $old);
            if ($new !== $old) {
                DB::table('sales')->where('id', $sale->id)->update(['animals' => json_encode($new)]);
            }
        }
    }

    /** @return list<int> */
    private function positions(?string $json): array
    {
        $list = json_decode($json ?? '[]', true);

        return is_array($list) ? array_values(array_map('intval', $list)) : [];
    }
}
