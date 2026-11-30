<?php

namespace App\Http\Controllers\Api\V1;

use App\Support\Access;
use App\Support\Ledger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Customers. Price list and credit limit can only be set by people with the edit-and-remove right, as on the page. */
class CustomerController extends ApiController
{
    public function show(Request $r, Ledger $ledger, string $id): JsonResponse
    {
        $this->mustView($r, 'custsec');
        $c = $this->store->find('customers', $id);
        if (! $c) {
            return $this->fail('That customer no longer exists.', 404, 'not_found');
        }
        $recent = fn (string $col) => $this->store->table($col)->where('customer_id', $id)
            ->orderByDesc('date')->orderByDesc('at')->limit(20)->get()
            ->map(fn ($row) => $this->store->toDoc($col, (array) $row))->values();

        return response()->json([
            ...$c,
            'balance' => $ledger->balance($id),
            'prices' => $ledger->prices($c['pl'] ?: null),
            'recentSales' => $recent('sales'),
            'recentPayments' => $recent('payments'),
        ]);
    }

    public function store(Request $r): JsonResponse
    {
        $this->mustWrite($r, 'customers');
        $data = $r->validate([
            'name' => ['required', 'string', 'max:160'],
            'phone' => ['nullable', 'string', 'max:40'],
            'rep' => ['required', 'string', 'max:40'],
            'openingBalance' => ['required', 'numeric', 'min:0'],
            'priceList' => ['nullable', 'string', 'max:40'],
            'creditLimit' => ['nullable', 'numeric', 'min:0'],
        ], [
            'rep.required' => __('Choose a sales rep for this customer.'),
            'openingBalance.required' => __('Enter the opening balance (0 if the customer owes nothing).'),
        ]);
        $name = trim($data['name']);
        if (collect($this->store->all('customers'))->contains(fn ($c) => Str::lower($c['name']) === Str::lower($name))) {
            return $this->fail('A customer with that name already exists.', 422, 'invalid_argument');
        }
        if (! $this->store->find('reps', $data['rep'])) {
            return $this->fail('That sales rep no longer exists.', 422, 'invalid_argument');
        }
        $record = [
            'name' => $name,
            'phone' => trim((string) ($data['phone'] ?? '')),
            'rep' => $data['rep'],
            'ob' => (float) $data['openingBalance'],
            'at' => $this->now(),
        ];
        if (Access::role($r->user())['manage']) {
            $pl = (string) ($data['priceList'] ?? '');
            if ($pl !== '' && ! $this->store->find('pricelists', $pl)) {
                return $this->fail('That price list no longer exists.', 422, 'invalid_argument');
            }
            $record['pl'] = $pl;
            $record['climit'] = $data['creditLimit'] ?? null;
        }
        $id = $this->store->add('customers', $record);

        return response()->json($this->store->find('customers', $id), 201);
    }
}
