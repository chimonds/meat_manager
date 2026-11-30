<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Api\V1\PaymentController;
use App\Support\Access;
use App\Support\SlaughterFees;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Paying slaughter fees to service providers (Expenses permission), and undoing a payment. */
class FeeController extends Controller
{
    public function __construct(private SlaughterFees $fees) {}

    private function fail(string $msg, int $status, string $code): JsonResponse
    {
        return response()->json(['message' => __($msg), 'code' => $code], $status);
    }

    /**
     * For the Android app: every provider with what they are owed and their unpaid fees
     * (oldest first), and the latest payments.
     */
    public function summary(Request $r): JsonResponse
    {
        if (Access::level($r->user(), 'exps') === 'none') {
            return $this->fail('Your role cannot see this page.', 403, 'permission_denied');
        }
        $unpaid = DB::table('slaughter_fees')->leftJoin('slaughters', 'slaughters.id', '=', 'slaughter_fees.slaughter_id')
            ->whereNull('slaughter_fees.payment_id')
            ->orderBy('slaughter_fees.date')->orderBy('slaughter_fees.at')
            ->get(['slaughter_fees.id', 'slaughter_fees.date', 'slaughter_fees.animal', 'slaughter_fees.kind',
                'slaughter_fees.provider_id', 'slaughter_fees.amount', 'slaughters.tag'])
            ->groupBy('provider_id');
        $paid = DB::table('slaughter_fees')->whereNotNull('payment_id')->groupBy('provider_id')
            ->selectRaw('provider_id, SUM(amount) AS paid')->pluck('paid', 'provider_id');

        $providers = DB::table('service_providers')->orderBy('name')->get()
            ->map(function ($p) use ($unpaid, $paid) {
                $fees = ($unpaid[$p->id] ?? collect())->map(fn ($f) => [
                    'id' => $f->id,
                    'date' => substr((string) $f->date, 0, 10),
                    'animal' => $f->animal,
                    'tag' => (string) $f->tag,
                    'kind' => $f->kind,
                    'amount' => (float) $f->amount,
                ])->values();

                return [
                    'id' => $p->id,
                    'name' => $p->name,
                    'role' => $p->role,
                    'phone' => (string) $p->phone,
                    'active' => (bool) $p->active,
                    'owed' => round($fees->sum('amount'), 2),
                    'paid' => round((float) ($paid[$p->id] ?? 0), 2),
                    'fees' => $fees,
                ];
            })
            // Providers with nothing owed and switched off are of no use when paying.
            ->filter(fn ($p) => $p['active'] || $p['owed'] > 0)->values();

        $payments = DB::table('fee_payments')->orderByDesc('date')->orderByDesc('at')->limit(30)->get()
            ->map(fn ($p) => [
                'id' => $p->id,
                'provider' => (string) $p->provider_id,
                'date' => substr((string) $p->date, 0, 10),
                'amount' => (float) $p->amount,
                'method' => (string) $p->method,
                'note' => (string) $p->note,
                'by' => (string) $p->entered_by,
            ]);

        return response()->json([
            'owed' => round($providers->sum('owed'), 2),
            // Fees with no provider (groupBy puts a missing provider under '').
            'unassigned' => ($unpaid[''] ?? collect())->count(),
            'providers' => $providers,
            'payments' => $payments,
        ]);
    }

    public function pay(Request $r): JsonResponse
    {
        if ($why = Access::denyWrite($r->user(), 'expenses', false)) {
            return $this->fail($why, 403, 'permission_denied');
        }
        $data = $r->validate([
            'provider' => ['required', 'string', 'max:40'],
            'fees' => ['required', 'array', 'min:1', 'max:5000'],
            'fees.*' => ['string', 'max:40'],
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.Carbon::now('UTC')->addHours(14)->toDateString()],
            'method' => ['required', 'in:'.implode(',', PaymentController::METHODS)],
            'note' => ['nullable', 'string', 'max:255'],
        ]);
        if (! DB::table('service_providers')->where('id', $data['provider'])->exists()) {
            return $this->fail('That provider no longer exists.', 404, 'not_found');
        }
        $result = $this->fees->pay($data['provider'], $data['fees'], [
            'date' => $data['date'],
            'method' => $data['method'],
            'note' => trim((string) ($data['note'] ?? '')),
            'by' => $r->user()->name,
        ]);
        if (is_array($result)) {
            return $this->fail($result['error'], 409, 'conflict');
        }

        return response()->json(['id' => $result], 201);
    }

    public function undo(Request $r, string $id): JsonResponse
    {
        if ($why = Access::denyWrite($r->user(), 'expenses', true)) {
            return $this->fail($why, 403, 'permission_denied');
        }
        if (! $this->fees->undo($id)) {
            return $this->fail('That payment no longer exists.', 404, 'not_found');
        }

        return response()->json(['ok' => true]);
    }
}
