<?php

namespace App\Http\Controllers\Api\V1;

use App\Support\Ledger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Money received from customers outside a sale. */
class PaymentController extends ApiController
{
    public const METHODS = ['Cash', 'Mobile money', 'Bank', 'Other'];

    public function index(Request $r): JsonResponse
    {
        $this->mustView($r, 'paysec');

        return response()->json($this->onDate('payments', $this->workDate($r)));
    }

    public function store(Request $r, Ledger $ledger): JsonResponse
    {
        $this->mustWrite($r, 'payments');
        $data = $r->validate([
            'date' => $this->dateRule(),
            'customer' => ['required', 'string', 'max:40'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'method' => ['required', 'in:'.implode(',', self::METHODS)],
            'note' => ['nullable', 'string', 'max:255'],
        ]);
        if (! $this->store->find('customers', $data['customer'])) {
            return $this->fail('That customer no longer exists.', 404, 'not_found');
        }
        $id = $this->store->add('payments', [
            'date' => $data['date'] ?? $this->workDate($r),
            'cust' => $data['customer'],
            'amount' => (float) $data['amount'],
            'method' => $data['method'],
            'note' => trim((string) ($data['note'] ?? '')),
            'by' => $r->user()->name,
            'at' => $this->now(),
        ]);

        return response()->json([
            ...$this->store->find('payments', $id),
            'balanceAfter' => $ledger->balance($data['customer']),
        ], 201);
    }
}
