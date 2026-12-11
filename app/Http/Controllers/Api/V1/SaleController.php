<?php

namespace App\Http\Controllers\Api\V1;

use App\Support\Access;
use App\Support\Ledger;
use App\Support\LiveSales;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Sales, with the checks the page makes: a price list the person's role may use (prices per
 * animal type), stock of that
 * animal type in the rep's cold room, credit limit, walk-ins pay in full.
 * Animals can also be sold alive (item "Live"): ticked from a delivery, at the price agreed with the buyer.
 */
class SaleController extends ApiController
{
    /** Items that can be sold: the price-list items, and animals sold alive. */
    public const ITEMS = [...Ledger::ITEMS, LiveSales::ITEM];

    /** "goat carcass" in English; each language orders the animal and item its own way. */
    private function product(string $animal, string $item): string
    {
        return Str::lower(__(':animal :item', ['animal' => __($animal), 'item' => __($item === 'Tripe' ? 'Tripe (Matumbo)' : $item)]));
    }

    public function index(Request $r): JsonResponse
    {
        $this->mustView($r, 'sales');

        return response()->json($this->onDate('sales', $this->workDate($r)));
    }

    /**
     * Animals that can be sold alive: received, not slaughtered and not sold yet (any condition),
     * optionally of one animal type, newest deliveries first.
     */
    public function liveAnimals(Request $r, LiveSales $live): JsonResponse
    {
        $this->mustView($r, 'sales');
        $type = (string) $r->query('animal', '');
        $lots = collect($this->store->all('lots'))
            ->filter(fn ($l) => $type === '' || $l['animal'] === $type)
            ->sortByDesc(fn ($l) => $l['date'].'|'.str_pad((string) $l['at'], 20, '0', STR_PAD_LEFT))->values();
        $slaughtered = DB::table('slaughters')->whereIn('lot_id', $lots->pluck('id'))->get(['lot_id', 'goat_index'])
            ->map(fn ($s) => $s->lot_id.':'.$s->goat_index)->flip();
        $sold = $live->soldFrom($lots->pluck('id')->all());

        $out = [];
        foreach ($lots as $lot) {
            foreach ($lot['weights'] ?? [] as $i => $weight) {
                if ($slaughtered->has($lot['id'].':'.$i) || isset($sold[$lot['id']][$i])) {
                    continue;
                }
                $out[] = [
                    'lot' => $lot['id'],
                    'idx' => $i,
                    'animal' => $lot['animal'],
                    'tag' => (string) ($lot['tags'][$i] ?? $lot['code'].'-'.($i + 1)),
                    'gender' => $lot['genders'][$i] ?? null,
                    'liveKg' => (float) $weight,
                    'lotCode' => $lot['code'],
                    'supplier' => $lot['supplier'],
                    'received' => $lot['date'],
                    'status' => $lot['conds'][$i] ?? 'fit',
                ];
            }
        }

        return response()->json($out);
    }

    public function store(Request $r, Ledger $ledger): JsonResponse
    {
        $this->mustWrite($r, 'sales');
        $data = $r->validate([
            'date' => $this->dateRule(),
            'customer' => ['nullable', 'string', 'max:40'],
            'newCustomer' => ['nullable', 'string', 'max:160'],
            'rep' => ['nullable', 'string', 'max:40'],
            'animal' => ['required', 'string', 'max:40'],
            'item' => ['required', 'in:'.implode(',', self::ITEMS)],
            'unit' => ['nullable', 'in:kg,pcs'],
            // Empty: the customer's own price list (the walk-in list for walk-ins), when the role allows it.
            'priceList' => ['nullable', 'string', 'max:40'],
            'qty' => ['required_unless:item,'.LiveSales::ITEM, 'nullable', 'numeric', 'gt:0'],
            'paid' => ['nullable', 'numeric', 'min:0'],
            // Animals sold alive: the delivery, the positions of its animals, and the price agreed for all of them.
            'lot' => ['required_if:item,'.LiveSales::ITEM, 'nullable', 'string', 'max:40'],
            'animals' => ['required_if:item,'.LiveSales::ITEM, 'nullable', 'array', 'max:500'],
            'animals.*' => ['integer', 'min:0', 'distinct'],
            'agreedPrice' => ['required_if:item,'.LiveSales::ITEM, 'nullable', 'numeric', 'gt:0'],
        ], [
            'lot.required_if' => __('Choose the delivery the animals come from.'),
            'animals.required_if' => __('Tick the animals sold.'),
            'agreedPrice.required_if' => __('Enter the price agreed with the buyer.'),
            'agreedPrice.gt' => __('Enter the price agreed with the buyer.'),
        ]);
        $newName = trim((string) ($data['newCustomer'] ?? ''));
        $customer = null;
        if ($newName !== '') {
            $customer = collect($this->store->all('customers'))->first(fn ($c) => Str::lower($c['name']) === Str::lower($newName));
            if (! $customer) {
                $this->mustWrite($r, 'customers');
            }
        } elseif (($data['customer'] ?? '') !== '') {
            $customer = $this->store->find('customers', $data['customer']);
            if (! $customer) {
                return $this->fail('That customer no longer exists.', 404, 'not_found');
            }
        }
        if ($customer && ! $customer['active']) {
            return $this->fail(__(':customer is switched off, so nothing can be sold to them. Switch them back on on the Customers page first.', ['customer' => $customer['name']]), 422, 'failed_precondition');
        }
        $walkIn = $newName === '' && ! $customer;

        // A customer with a sales rep always buys through that rep.
        $repId = $customer && $customer['rep'] && $this->store->find('reps', $customer['rep']) ? $customer['rep'] : (string) ($data['rep'] ?? '');
        $rep = $repId !== '' ? $this->store->find('reps', $repId) : null;
        if (! $rep) {
            return $this->fail('Choose the sales rep.', 422, 'invalid_argument');
        }
        $room = $rep['cr'] ? $this->store->find('coldrooms', $rep['cr']) : null;

        $animal = $this->store->find('animals', $data['animal']);
        if (! $animal) {
            return $this->fail('Choose the animal type.', 422, 'invalid_argument');
        }
        $item = $data['item'];
        if ($item === LiveSales::ITEM) {
            return $this->sellLive($r, $ledger, $data, $customer, $newName, $walkIn, $rep, $room, $animal);
        }
        if (! $room) {
            return $this->fail('This sales rep has no cold room. Set one on the Sales reps page first.', 422, 'invalid_argument');
        }
        $priceList = (string) ($data['priceList'] ?? '') ?: (($customer['pl'] ?? '') ?: (string) $ledger->walkInPriceListId());
        if ($priceList === '' || ! $this->store->find('pricelists', $priceList)) {
            return $this->fail('Choose a price list.', 422, 'invalid_argument');
        }
        if (! Access::mayUsePriceList($r->user(), $priceList)) {
            return $this->fail('Your role cannot sell with this price list.', 403, 'permission_denied');
        }
        $qty = (float) $data['qty'];
        $price = $ledger->price($priceList, $animal['id'], $item);
        if ($price === null) {
            return $this->fail(__('No price is set for :product in this price list. Ask an administrator to add it in the Prices tab.', ['product' => $this->product($animal['name'], $item)]), 422, 'invalid_argument');
        }
        $total = round($qty * $price, 2);
        $paid = array_key_exists('paid', $data) && $data['paid'] !== null ? (float) $data['paid'] : ($walkIn ? $total : 0.0);
        if ($paid > $total + 1e-9) {
            return $this->fail(__('Amount paid cannot be more than the sale total (:total). Record extra money as a payment.', ['total' => number_format($total, 2)]), 422, 'invalid_argument');
        }
        if ($walkIn && $paid < $total - 1e-9) {
            return $this->fail('Walk-in customers pay in full at the sale. To sell on credit, choose or add a named customer.', 422, 'invalid_argument');
        }
        $unit = match ($item) {
            'Head', 'Skin' => 'pcs',
            'Carcass', 'Tripe' => 'kg',
            default => $data['unit'] ?? 'pcs',
        };

        // One sale per cold room at a time, so two phones cannot sell the same stock.
        return Cache::lock('sales:'.$room['id'], 10)->block(5, function () use ($r, $ledger, $data, $customer, $newName, $rep, $room, $animal, $item, $qty, $price, $priceList, $total, $paid, $unit) {
            $stock = $ledger->stock($animal['id'], $item, $room['id']);
            if ($stock !== null && $qty > $stock + 1e-9) {
                return $this->fail(__('Not enough stock. Only :qty :unit of :product left in :room.', [
                    'qty' => rtrim(rtrim(number_format($stock, 3, '.', ''), '0'), '.'),
                    'unit' => in_array($item, ['Head', 'Skin'], true) ? 'pcs' : 'kg',
                    'product' => $this->product($animal['name'], $item),
                    'room' => $room['name'],
                ]), 422, 'invalid_argument');
            }

            return $this->record($r, $ledger, $customer, $newName, [
                'date' => $data['date'] ?? $this->workDate($r),
                'rep' => $rep['id'],
                'cr' => $room['id'],
                'animal' => $animal['id'],
                'item' => $item,
                'qty' => $qty,
                'unit' => $unit,
                'price' => $price,
                'pl' => $priceList,
                'total' => $total,
                'paid' => $paid,
            ]);
        });
    }

    /**
     * Animals sold alive, at the price agreed with the buyer for all of them. They must still be
     * waiting: not slaughtered, not sold, and not being recorded as slaughtered on another device.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>|null  $customer
     * @param  array<string, mixed>  $rep
     * @param  array<string, mixed>|null  $room
     * @param  array<string, mixed>  $animal
     */
    private function sellLive(Request $r, Ledger $ledger, array $data, ?array $customer, string $newName, bool $walkIn, array $rep, ?array $room, array $animal): JsonResponse
    {
        $lot = $this->store->find('lots', (string) $data['lot']);
        if (! $lot || $lot['animal'] !== $animal['id']) {
            return $this->fail('Choose the delivery the animals come from.', 422, 'invalid_argument');
        }
        $positions = array_values(array_map('intval', $data['animals'] ?? []));
        if (! $positions) {
            return $this->fail('Tick the animals sold.', 422, 'invalid_argument');
        }
        foreach ($positions as $i) {
            if (! array_key_exists($i, $lot['weights'] ?? [])) {
                return $this->fail('That animal was not found in the delivery.', 404, 'not_found');
            }
        }
        $total = round((float) $data['agreedPrice'], 2);
        $paid = array_key_exists('paid', $data) && $data['paid'] !== null ? (float) $data['paid'] : ($walkIn ? $total : 0.0);
        if ($paid > $total + 1e-9) {
            return $this->fail(__('Amount paid cannot be more than the sale total (:total). Record extra money as a payment.', ['total' => number_format($total, 2)]), 422, 'invalid_argument');
        }
        if ($walkIn && $paid < $total - 1e-9) {
            return $this->fail('Walk-in customers pay in full at the sale. To sell on credit, choose or add a named customer.', 422, 'invalid_argument');
        }

        // The same lock as editing a delivery, so its animals cannot move while they are sold.
        return Cache::lock('deliveries', 10)->block(5, function () use ($r, $ledger, $data, $customer, $newName, $rep, $room, $animal, $lot, $positions, $total, $paid) {
            $slaughtered = DB::table('slaughters')->where('lot_id', $lot['id'])->pluck('goat_index')->map(fn ($i) => (int) $i)->all();
            $sold = app(LiveSales::class)->soldFromLot($lot['id']);
            $recording = DB::table('goat_claims')->whereIn('id', array_map(fn ($i) => $lot['id'].'_'.$i, $positions))
                ->where('lease_expires', '>', $this->now())->pluck('id')->map(fn ($c) => (int) Str::afterLast($c, '_'))->all();
            foreach ($positions as $i) {
                if (in_array($i, $slaughtered, true) || isset($sold[$i]) || in_array($i, $recording, true)) {
                    return $this->fail('Animal :tag is no longer waiting: it was slaughtered or sold.', 409, 'conflict', ['tag' => (string) ($lot['tags'][$i] ?? $lot['code'].'-'.($i + 1))]);
                }
            }
            sort($positions);

            return $this->record($r, $ledger, $customer, $newName, [
                'date' => $data['date'] ?? $this->workDate($r),
                'rep' => $rep['id'],
                'cr' => $room['id'] ?? '',
                'animal' => $animal['id'],
                'item' => LiveSales::ITEM,
                'qty' => count($positions),
                'unit' => 'pcs',
                'price' => round($total / count($positions), 2),
                'total' => $total,
                'paid' => $paid,
                'lot' => $lot['id'],
                'idxs' => $positions,
            ]);
        });
    }

    /**
     * Checks the credit limit, adds a new customer if one was named, and saves the sale.
     *
     * @param  array<string, mixed>|null  $customer
     * @param  array<string, mixed>  $sale
     */
    private function record(Request $r, Ledger $ledger, ?array $customer, string $newName, array $sale): JsonResponse
    {
        if ($customer && $customer['climit'] !== null) {
            $after = $ledger->balance($customer['id']) + ($sale['total'] - $sale['paid']);
            if ($after > $customer['climit'] + 1e-9) {
                return $this->fail(__('This sale would take the balance of :customer to :balance, above the credit limit of :limit. Reduce the sale or record a payment first.', [
                    'customer' => $customer['name'],
                    'balance' => number_format($after, 2),
                    'limit' => number_format($customer['climit'], 2),
                ]), 422, 'invalid_argument');
            }
        }
        $customerId = $customer['id'] ?? '';
        if (! $customer && $newName !== '') {
            $customerId = $this->store->add('customers', ['name' => $newName, 'at' => $this->now()]);
        }

        $id = $this->store->add('sales', [...$sale, 'cust' => $customerId, 'by' => $r->user()->name, 'at' => $this->now()]);

        return response()->json($this->store->find('sales', $id), 201);
    }
}
