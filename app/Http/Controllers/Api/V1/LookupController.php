<?php

namespace App\Http\Controllers\Api\V1;

use App\Support\Access;
use App\Support\Ledger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Everything the Android forms need to fill their pickers, in one call:
 * animal types, cold rooms with stock per animal type, sales reps, customers with
 * balance and prices (per animal type and item), the price lists the person may sell with, suppliers.
 */
class LookupController extends ApiController
{
    public function __invoke(Request $r, Ledger $ledger): JsonResponse
    {
        if (! Access::canRead($r->user())) {
            return $this->fail('Your account has no access to any page.', 403, 'permission_denied');
        }

        $stock = $ledger->stockByRoom();
        $animals = collect($this->store->all('animals'))->sortBy('at')
            ->map(fn ($a) => [
                'id' => $a['id'],
                'name' => $a['name'],
                'carcassPct' => $a['carcassPct'],
                'tripeMax' => $a['tripeMax'],
                'minLive' => $a['minLive'] ?? null,
                'fees' => ['owner' => $a['feeOwner'], 'slaughter' => $a['feeSlaughter'], 'vet' => $a['feeVet']],
            ])->values();
        $providers = collect($this->store->all('providers'))->where('active', true)->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->map(fn ($p) => ['id' => $p['id'], 'name' => $p['name'], 'role' => $p['role']])->values();
        // The providers on the latest slaughter, offered first on the next one.
        $last = DB::table('slaughters')->where(fn ($q) => $q->whereNotNull('owner_id')->orWhereNotNull('slaughterer_id')->orWhereNotNull('vet_id'))
            ->orderByDesc('at')->first(['owner_id', 'slaughterer_id', 'vet_id']);
        $coldRooms = collect($this->store->all('coldrooms'))->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->map(fn ($c) => ['id' => $c['id'], 'name' => $c['name'], 'stock' => (object) ($stock[$c['id']] ?? [])])->values();
        $reps = collect($this->store->all('reps'))->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->map(fn ($p) => ['id' => $p['id'], 'name' => $p['name'], 'coldRoom' => $p['cr']])->values();

        $balances = $ledger->balances();
        $prices = [];
        $customers = collect($this->store->all('customers'))->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->map(function ($c) use ($ledger, $balances, &$prices) {
                $pl = $c['pl'] ?: '';
                $prices[$pl] ??= $ledger->prices($pl);

                return [
                    'id' => $c['id'],
                    'name' => $c['name'],
                    'phone' => $c['phone'],
                    'rep' => $c['rep'],
                    'balance' => $balances[$c['id']] ?? 0,
                    'creditLimit' => $c['climit'],
                    // Switched-off customers stay listed for names and payments, but cannot buy.
                    'active' => $c['active'],
                    'priceList' => $pl,
                    'prices' => $prices[$pl],
                ];
            })->values();

        return response()->json([
            'today' => Carbon::now('UTC')->toDateString(),
            'animals' => $animals,
            'providers' => $providers,
            'lastProviders' => ['owner' => $last->owner_id ?? null, 'slaughter' => $last->slaughterer_id ?? null, 'vet' => $last->vet_id ?? null],
            'items' => SaleController::ITEMS,
            'paymentMethods' => PaymentController::METHODS,
            'coldRooms' => $coldRooms,
            'reps' => $reps,
            'customers' => $customers,
            'walkInPrices' => $ledger->prices(null),
            'walkInPriceList' => (string) $ledger->walkInPriceListId(),
            // Only the lists this person's role may sell with, by name.
            'priceLists' => collect($this->store->all('pricelists'))->whereIn('id', Access::priceListIds($r->user()))
                ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
                ->map(fn ($p) => ['id' => $p['id'], 'name' => $p['name'], 'kind' => $p['kind'], 'prices' => $ledger->prices($p['id'])])->values(),
            'suppliers' => collect($this->store->all('suppliers'))->pluck('name')->sort(SORT_NATURAL | SORT_FLAG_CASE)->values(),
        ]);
    }
}
