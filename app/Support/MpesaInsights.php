<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * How customers buy, from the M-Pesa payments received (paid in, completed). A customer is a payer
 * M-Pesa gives a phone for (see MpesaStatement::payer); payments with no phone, such as Bonga points,
 * count in the takings but not as customers. A visit is a day on which a customer paid, however many
 * payments they made that day.
 *
 * Figures are for the chosen dates; earlier payments are read too, to tell new customers from
 * returning ones and to find regulars who have stopped coming.
 */
class MpesaInsights
{
    /** Visits in the period → the band a customer falls in. */
    public const FREQUENCY_BANDS = [[1, 1, '1 visit'], [2, 3, '2–3 visits'], [4, 7, '4–7 visits'], [8, 15, '8–15 visits'], [16, PHP_INT_MAX, '16 or more visits']];

    /** Payment size bands: [from, below, label]. */
    public const SIZE_BANDS = [[0, 100, 'Under 100'], [100, 200, '100–199'], [200, 500, '200–499'], [500, 1000, '500–999'], [1000, 2500, '1,000–2,499'], [2500, PHP_INT_MAX, '2,500 or more']];

    /** A regular: a customer with at least this many visits. */
    public const REGULAR_VISITS = 3;

    /** How many customers the regulars list shows. */
    public const TOP = 50;

    /**
     * @return array<string, mixed>
     */
    public function build(?string $from, ?string $to): array
    {
        $to ??= CarbonImmutable::today()->toDateString();

        $payments = DB::table('mpesa_transactions')
            ->select(['completion_time', 'details', 'paid_in', 'transaction_type'])
            ->where('paid_in', '>', 0)
            ->whereNotNull('completion_time')
            ->where('completion_time', '<=', $to.' 23:59:59')
            ->where(fn ($q) => $q->whereNull('transaction_status')->orWhere('transaction_status', 'Completed'))
            ->orderBy('completion_time')
            ->get();

        $from ??= $payments->isEmpty() ? $to : substr((string) $payments->first()->completion_time, 0, 10);

        /** @var array<string, array{name: string, phone: string, days: array<string, float>, payments: int, total: float, before: bool}> $people */
        $people = [];
        $daily = [];
        $hours = array_fill(0, 24, ['payments' => 0, 'amount' => 0.0]);
        $weekdays = array_fill(1, 7, ['payments' => 0, 'amount' => 0.0]);
        $sizes = array_fill(0, count(self::SIZE_BANDS), ['payments' => 0, 'amount' => 0.0]);
        $channels = [];
        $amounts = [];
        $other = ['payments' => 0, 'amount' => 0.0];

        foreach ($payments as $p) {
            $time = (string) $p->completion_time;
            $day = substr($time, 0, 10);
            $amount = (float) $p->paid_in;
            $payer = MpesaStatement::payer((string) $p->details);
            $inPeriod = $day >= $from;

            if ($payer['phone'] !== '') {
                $person = &$people[$payer['key']];
                $person ??= ['name' => $payer['name'], 'phone' => $payer['phone'], 'days' => [], 'allDays' => [], 'payments' => 0, 'total' => 0.0, 'first' => $day];
                $person['name'] = $payer['name'];
                $person['allDays'][$day] = true;
                if ($inPeriod) {
                    $person['days'][$day] = ($person['days'][$day] ?? 0) + $amount;
                    $person['payments']++;
                    $person['total'] += $amount;
                }
                unset($person);
            }
            if (! $inPeriod) {
                continue;
            }

            $amounts[] = $amount;
            $daily[$day] ??= ['payments' => 0, 'amount' => 0.0, 'customers' => [], 'new' => 0];
            $daily[$day]['payments']++;
            $daily[$day]['amount'] += $amount;
            if ($payer['phone'] !== '') {
                $daily[$day]['customers'][$payer['key']] = true;
            } else {
                $other['payments']++;
                $other['amount'] += $amount;
            }

            $hour = (int) substr($time, 11, 2);
            $hours[$hour]['payments']++;
            $hours[$hour]['amount'] += $amount;
            $weekday = (int) CarbonImmutable::parse($day)->isoWeekday();
            $weekdays[$weekday]['payments']++;
            $weekdays[$weekday]['amount'] += $amount;
            foreach (self::SIZE_BANDS as $i => [$low, $below]) {
                if ($amount >= $low && $amount < $below) {
                    $sizes[$i]['payments']++;
                    $sizes[$i]['amount'] += $amount;
                }
            }
            $type = trim((string) $p->transaction_type) ?: 'Other';
            $channels[$type] ??= ['payments' => 0, 'amount' => 0.0];
            $channels[$type]['payments']++;
            $channels[$type]['amount'] += $amount;
        }

        $customers = array_filter($people, fn ($p) => $p['payments'] > 0);
        foreach ($customers as $person) {
            if ($person['first'] >= $from && isset($daily[$person['first']])) {
                $daily[$person['first']]['new']++;
            }
        }

        return [
            'from' => $from,
            'to' => $to,
            'summary' => $this->summary($customers, $amounts, $other, $from),
            'daily' => $this->daily($daily, $from, $to),
            'hours' => array_map(fn ($h, $i) => ['hour' => $i, ...$h], $hours, array_keys($hours)),
            'weekdays' => $this->weekdays($weekdays, $from, $to),
            'frequency' => $this->frequency($customers),
            'sizes' => array_map(fn ($band, $s) => ['band' => $band[2], ...$s], self::SIZE_BANDS, $sizes),
            'channels' => collect($channels)->map(fn ($c, $type) => ['type' => $type, ...$c])->sortByDesc('amount')->values()->all(),
            'regulars' => $this->regulars($customers, $to),
            'lapsed' => $this->lapsed($people, $to),
        ];
    }

    /**
     * @param  array<string, array<string, mixed>>  $customers
     * @param  list<float>  $amounts
     * @param  array{payments: int, amount: float}  $other
     * @return array<string, int|float|null>
     */
    private function summary(array $customers, array $amounts, array $other, string $from): array
    {
        $visits = array_sum(array_map(fn ($p) => count($p['days']), $customers));
        $returning = array_filter($customers, fn ($p) => count($p['days']) >= 2);
        $regulars = array_filter($customers, fn ($p) => count($p['days']) >= self::REGULAR_VISITS);
        $customerTakings = array_sum(array_column($customers, 'total'));
        $regularTakings = array_sum(array_column($regulars, 'total'));
        $regularVisits = array_sum(array_map(fn ($p) => count($p['days']), $regulars));
        sort($amounts);
        $count = count($amounts);

        return [
            'payments' => $count,
            'takings' => array_sum($amounts),
            'averagePayment' => $count ? array_sum($amounts) / $count : 0,
            'medianPayment' => $count ? ($count % 2 ? $amounts[intdiv($count, 2)] : ($amounts[$count / 2 - 1] + $amounts[$count / 2]) / 2) : 0,
            'customers' => count($customers),
            'newCustomers' => count(array_filter($customers, fn ($p) => $p['first'] >= $from)),
            'visits' => $visits,
            'visitsPerCustomer' => $customers ? $visits / count($customers) : 0,
            'spendPerVisit' => $visits ? $customerTakings / $visits : 0,
            'returningCustomers' => count($returning),
            'regulars' => count($regulars),
            'regularShareOfTakings' => $customerTakings > 0 ? $regularTakings / $customerTakings : 0,
            'regularSpendPerVisit' => $regularVisits ? $regularTakings / $regularVisits : 0,
            'otherPayments' => $other['payments'],
            'otherTakings' => $other['amount'],
        ];
    }

    /**
     * Every day of the period, with the days nobody paid as zero.
     *
     * @param  array<string, array<string, mixed>>  $daily
     * @return list<array{date: string, payments: int, amount: float, customers: int, new: int}>
     */
    private function daily(array $daily, string $from, string $to): array
    {
        $rows = [];
        for ($day = CarbonImmutable::parse($from), $end = CarbonImmutable::parse($to), $guard = 0; $day <= $end && $guard < 4000; $day = $day->addDay(), $guard++) {
            $d = $daily[$day->toDateString()] ?? null;
            $rows[] = [
                'date' => $day->toDateString(),
                'payments' => $d['payments'] ?? 0,
                'amount' => $d['amount'] ?? 0.0,
                'customers' => $d ? count($d['customers']) : 0,
                'new' => $d['new'] ?? 0,
            ];
        }

        return $rows;
    }

    /**
     * Totals for each day of the week, and the average for one such day in the period.
     *
     * @param  array<int, array{payments: int, amount: float}>  $weekdays
     * @return list<array<string, mixed>>
     */
    private function weekdays(array $weekdays, string $from, string $to): array
    {
        $occurrences = array_fill(1, 7, 0);
        for ($day = CarbonImmutable::parse($from), $end = CarbonImmutable::parse($to), $guard = 0; $day <= $end && $guard < 4000; $day = $day->addDay(), $guard++) {
            $occurrences[$day->isoWeekday()]++;
        }
        $names = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];

        return array_map(fn ($i) => [
            'day' => $names[$i],
            'payments' => $weekdays[$i]['payments'],
            'amount' => $weekdays[$i]['amount'],
            'days' => $occurrences[$i],
            'paymentsPerDay' => $occurrences[$i] ? $weekdays[$i]['payments'] / $occurrences[$i] : 0,
            'amountPerDay' => $occurrences[$i] ? $weekdays[$i]['amount'] / $occurrences[$i] : 0,
        ], array_keys($names));
    }

    /**
     * @param  array<string, array<string, mixed>>  $customers
     * @return list<array<string, mixed>>
     */
    private function frequency(array $customers): array
    {
        $total = array_sum(array_column($customers, 'total'));

        return array_map(function ($band) use ($customers, $total) {
            [$low, $high, $label] = $band;
            $in = array_filter($customers, fn ($p) => count($p['days']) >= $low && count($p['days']) <= $high);
            $takings = array_sum(array_column($in, 'total'));
            $visits = array_sum(array_map(fn ($p) => count($p['days']), $in));

            return [
                'band' => $label,
                'customers' => count($in),
                'shareOfCustomers' => $customers ? count($in) / count($customers) : 0,
                'takings' => $takings,
                'shareOfTakings' => $total > 0 ? $takings / $total : 0,
                'spendPerVisit' => $visits ? $takings / $visits : 0,
                'spendPerCustomer' => $in ? $takings / count($in) : 0,
            ];
        }, self::FREQUENCY_BANDS);
    }

    /**
     * The customers who came most often in the period.
     *
     * @param  array<string, array<string, mixed>>  $customers
     * @return list<array<string, mixed>>
     */
    private function regulars(array $customers, string $to): array
    {
        $rows = array_map(fn ($p) => $this->customerRow($p, array_keys($p['days']), $to) + [
            'payments' => $p['payments'],
            'total' => $p['total'],
            'spendPerVisit' => $p['total'] / max(1, count($p['days'])),
        ], array_values($customers));
        usort($rows, fn ($a, $b) => [$b['visits'], $b['total']] <=> [$a['visits'], $a['total']]);

        return array_slice($rows, 0, self::TOP);
    }

    /**
     * Customers who came regularly but have not paid for much longer than they used to go between visits.
     *
     * @param  array<string, array<string, mixed>>  $people
     * @return list<array<string, mixed>>
     */
    private function lapsed(array $people, string $to): array
    {
        $rows = [];
        foreach ($people as $p) {
            $days = array_keys($p['allDays']);
            if (count($days) < self::REGULAR_VISITS) {
                continue;
            }
            $row = $this->customerRow($p, $days, $to);
            if ($row['overdue']) {
                $rows[] = $row;
            }
        }
        usort($rows, fn ($a, $b) => [$b['visits'], $b['daysSinceLast']] <=> [$a['visits'], $a['daysSinceLast']]);

        return array_slice($rows, 0, self::TOP);
    }

    /**
     * A customer's visits: how many, the usual gap between them, and whether they are overdue
     * (gone more than twice their usual gap, and at least a week).
     *
     * @param  array<string, mixed>  $person
     * @param  list<string>  $days
     * @return array<string, mixed>
     */
    private function customerRow(array $person, array $days, string $to): array
    {
        sort($days);
        $allDays = array_keys($person['allDays']);
        sort($allDays);
        $gaps = [];
        for ($i = 1; $i < count($allDays); $i++) {
            $gaps[] = CarbonImmutable::parse($allDays[$i - 1])->diffInDays(CarbonImmutable::parse($allDays[$i]));
        }
        $usualGap = $gaps ? array_sum($gaps) / count($gaps) : null;
        $last = end($allDays);
        $since = (int) CarbonImmutable::parse($last)->diffInDays(CarbonImmutable::parse($to));

        return [
            'name' => $person['name'],
            'phone' => $person['phone'],
            'visits' => count($days),
            'firstVisit' => $person['first'],
            'lastVisit' => $last,
            'usualGap' => $usualGap,
            'daysSinceLast' => $since,
            'overdue' => $usualGap !== null && count($allDays) >= self::REGULAR_VISITS && $since >= 7 && $since > 2 * $usualGap,
        ];
    }
}
