<?php

namespace App\Http\Controllers\Api\V1;

use App\Support\Access;
use App\Support\Ledger;
use App\Support\LiveSales;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The few figures on the Android home screen for one working date. Each figure is sent only to
 * people who can see the page it comes from, and is null otherwise. Sales also come as a total
 * for each of the seven days up to the working date, for the home screen's graph.
 */
class DashboardController extends ApiController
{
    public function __invoke(Request $r, Ledger $ledger, LiveSales $live): JsonResponse
    {
        $date = $this->workDate($r);
        $sees = fn (string $section): bool => Access::level($r->user(), $section) !== 'none';

        $out = [
            'date' => $date,
            'received' => null,
            'slaughtered' => null,
            'condemned' => null,
            'waiting' => null,
            'salesTotal' => null,
            'salesPaid' => null,
            'salesByDay' => null,
            'payments' => null,
            'owed' => null,
        ];

        if ($sees('recv')) {
            $out['received'] = (int) DB::table('lots')->where('date', $date)->sum('goat_count');
        }
        if ($sees('slau')) {
            $slaughtered = DB::table('slaughters')->where('date', $date)
                ->selectRaw('COUNT(*) AS heads, SUM(CASE WHEN condemned THEN 1 ELSE 0 END) AS condemned')->first();
            $out['slaughtered'] = (int) $slaughtered->heads;
            $out['condemned'] = (int) $slaughtered->condemned;
        }
        if ($sees('recv') || $sees('slau')) {
            $out['waiting'] = $this->waiting($live);
        }
        if ($sees('sales')) {
            $sales = DB::table('sales')->where('date', $date)->selectRaw('SUM(total) AS total, SUM(paid) AS paid')->first();
            $out['salesTotal'] = round((float) $sales->total, 2);
            $out['salesPaid'] = round((float) $sales->paid, 2);
            $out['salesByDay'] = $this->salesByDay($date);
        }
        if ($sees('paysec')) {
            $out['payments'] = round((float) DB::table('payments')->where('date', $date)->sum('amount'), 2);
        }
        if ($sees('custsec')) {
            $out['owed'] = round(array_sum(array_filter($ledger->balances(), fn (float $b) => $b > 0)), 2);
        }

        return response()->json($out);
    }

    /**
     * Sales total of each of the seven days ending on $date, oldest first; days without sales are 0.
     *
     * @return list<array{date: string, total: float}>
     */
    private function salesByDay(string $date): array
    {
        $last = Carbon::parse($date);
        $first = $last->copy()->subDays(6);
        $totals = DB::table('sales')->whereBetween('date', [$first->toDateString(), $date])
            ->groupBy('date')->selectRaw('date, SUM(total) AS total')->get()
            ->mapWithKeys(fn ($row) => [substr((string) $row->date, 0, 10) => (float) $row->total]);

        $out = [];
        for ($day = $first; $day->lte($last); $day = $day->copy()->addDay()) {
            $out[] = ['date' => $day->toDateString(), 'total' => round($totals[$day->toDateString()] ?? 0.0, 2)];
        }

        return $out;
    }

    /** Animals received and neither slaughtered nor sold alive yet, on any date. */
    private function waiting(LiveSales $live): int
    {
        $lotIds = DB::table('lots')->pluck('id')->all();
        $received = (int) DB::table('lots')->sum('goat_count');
        $slaughtered = DB::table('slaughters')->whereIn('lot_id', $lotIds)->count();
        $sold = array_sum(array_map('count', $live->soldFrom($lotIds)));

        return max(0, $received - $slaughtered - $sold);
    }
}
