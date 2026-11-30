<?php

namespace App\Http\Controllers\Api\V1;

use App\Support\Ledger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Sales, with the checks the page makes: price list (per animal type), stock of that
 * animal type in the rep's cold room, credit limit, walk-ins pay in full.
 */
class SaleController extends ApiController
{
    public function index(Request $r): JsonResponse
    {
        $this->mustView($r, 'sales');

        return response()->json($this->onDate('sales', $this->workDate($r)));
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
            'item' => ['required', 'in:'.implode(',', Ledger::ITEMS)],
            'unit' => ['nullable', 'in:kg,pcs'],
            'qty' => ['required', 'numeric', 'gt:0'],
            'paid' => ['nullable', 'numeric', 'min:0'],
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
        $walkIn = $newName === '' && ! $customer;

        // A customer with a sales rep always buys through that rep.
        $repId = $customer && $customer['rep'] && $this->store->find('reps', $customer['rep']) ? $customer['rep'] : (string) ($data['rep'] ?? '');
        $rep = $repId !== '' ? $this->store->find('reps', $repId) : null;
        if (! $rep) {
            return $this->fail('Choose the sales rep.', 422, 'invalid_argument');
        }
        $room = $rep['cr'] ? $this->store->find('coldrooms', $rep['cr']) : null;
        if (! $room) {
            return $this->fail('This sales rep has no cold room. Set one on the Sales reps page first.', 422, 'invalid_argument');
        }

        $animal = $this->store->find('animals', $data['animal']);
        if (! $animal) {
            return $this->fail('Choose the animal type.', 422, 'invalid_argument');
        }
        $item = $data['item'];
        $qty = (float) $data['qty'];
        $price = $ledger->price($customer['pl'] ?? null, $animal['id'], $item);
        if ($price === null) {
            return $this->fail('No price is set for '.Str::lower($animal['name'].' '.$item).' for this customer. Ask an administrator to add it in the Prices tab.', 422, 'invalid_argument');
        }
        $total = round($qty * $price, 2);
        $paid = array_key_exists('paid', $data) && $data['paid'] !== null ? (float) $data['paid'] : ($walkIn ? $total : 0.0);
        if ($paid > $total + 1e-9) {
            return $this->fail('Amount paid cannot be more than the sale total ('.number_format($total, 2).'). Record extra money as a payment.', 422, 'invalid_argument');
        }
        if ($walkIn && $paid < $total - 1e-9) {
            return $this->fail('Walk-in customers pay in full at the sale. To sell on credit, choose or add a named customer.', 422, 'invalid_argument');
        }
        $unit = match ($item) {
            'Head' => 'pcs',
            'Carcass', 'Tripe' => 'kg',
            default => $data['unit'] ?? 'pcs',
        };

        // One sale per cold room at a time, so two phones cannot sell the same stock.
        return Cache::lock('sales:'.$room['id'], 10)->block(5, function () use ($r, $ledger, $data, $customer, $newName, $rep, $room, $animal, $item, $qty, $price, $total, $paid, $unit) {
            $stock = $ledger->stock($animal['id'], $item, $room['id']);
            if ($stock !== null && $qty > $stock + 1e-9) {
                return $this->fail('Not enough stock. Only '.rtrim(rtrim(number_format($stock, 3, '.', ''), '0'), '.').' '.($item === 'Head' ? 'pcs' : 'kg').' of '.Str::lower($animal['name'].' '.$item).' left in '.$room['name'].'.', 422, 'invalid_argument');
            }
            if ($customer && $customer['climit'] !== null) {
                $after = $ledger->balance($customer['id']) + ($total - $paid);
                if ($after > $customer['climit'] + 1e-9) {
                    return $this->fail('This sale would take '.$customer['name'].'’s balance to '.number_format($after, 2).', above the credit limit of '.number_format($customer['climit'], 2).'. Reduce the sale or record a payment first.', 422, 'invalid_argument');
                }
            }
            $customerId = $customer['id'] ?? '';
            if (! $customer && $newName !== '') {
                $customerId = $this->store->add('customers', ['name' => $newName, 'at' => $this->now()]);
            }

            $id = $this->store->add('sales', [
                'date' => $data['date'] ?? $this->workDate($r),
                'cust' => $customerId,
                'rep' => $rep['id'],
                'cr' => $room['id'],
                'animal' => $animal['id'],
                'item' => $item,
                'qty' => $qty,
                'unit' => $unit,
                'price' => $price,
                'total' => $total,
                'paid' => $paid,
                'by' => $r->user()->name,
                'at' => $this->now(),
            ]);

            return response()->json($this->store->find('sales', $id), 201);
        });
    }
}
