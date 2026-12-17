<?php

namespace App\Http\Controllers;

use App\Support\Access;
use App\Support\DocumentStore;
use App\Support\EncryptedWorkbook;
use App\Support\MpesaInsights;
use App\Support\MpesaStatement;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * The M-Pesa page: transactions uploaded from M-Pesa statements. Seeing them needs access
 * to the Payments page; uploading needs "view and add" there.
 */
class MpesaController extends Controller
{
    private const SECTION = 'paysec';

    private function deny(string $message): JsonResponse
    {
        return response()->json(['message' => __($message), 'code' => 'permission_denied'], 403);
    }

    /** Transactions completed between from and to (both optional, YYYY-MM-DD), newest first. */
    public function index(Request $r): JsonResponse
    {
        if (Access::level($r->user(), self::SECTION) === 'none') {
            return $this->deny('Your role cannot see this page.');
        }
        $data = $r->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $rows = DB::table('mpesa_transactions')
            ->when($data['from'] ?? null, fn ($q, $from) => $q->where('completion_time', '>=', $from.' 00:00:00'))
            ->when($data['to'] ?? null, fn ($q, $to) => $q->where('completion_time', '<=', $to.' 23:59:59'))
            ->orderByDesc('completion_time')->orderByDesc('receipt_no')->orderByDesc('paid_in')
            ->get()
            ->map(fn ($t) => [
                'payer' => MpesaStatement::payer((string) $t->details),
                'id' => $t->id,
                'receiptNo' => $t->receipt_no,
                'completionTime' => $t->completion_time,
                'details' => (string) $t->details,
                'transactionStatus' => (string) $t->transaction_status,
                'paidIn' => (float) $t->paid_in,
                'withdrawn' => (float) $t->withdrawn,
                'transactionType' => (string) $t->transaction_type,
                'by' => (string) $t->entered_by,
                'at' => (int) $t->at,
            ]);

        return response()->json($rows);
    }

    /**
     * M-Pesa money received on each day from from to to (by default the first payment to today),
     * days without payments included as zero: the line on the Summary page.
     */
    public function daily(Request $r): JsonResponse
    {
        if (Access::level($r->user(), self::SECTION) === 'none') {
            return $this->deny('Your role cannot see this page.');
        }
        $data = $r->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $paid = DB::table('mpesa_transactions')
            ->where('paid_in', '>', 0)
            ->whereNotNull('completion_time')
            ->where(fn ($q) => $q->whereNull('transaction_status')->orWhere('transaction_status', 'Completed'));
        $to = $data['to'] ?? now()->toDateString();
        $from = $data['from'] ?? substr((string) $paid->clone()->min('completion_time'), 0, 10);
        if ($from === '') {
            return response()->json([]);
        }

        $totals = $paid->clone()
            ->whereBetween('completion_time', [$from.' 00:00:00', $to.' 23:59:59'])
            ->selectRaw('DATE(completion_time) as day, COUNT(*) as payments, SUM(paid_in) as amount')
            ->groupByRaw('DATE(completion_time)')
            ->get()->keyBy('day');

        $rows = [];
        for ($day = CarbonImmutable::parse($from), $end = CarbonImmutable::parse($to), $guard = 0; $day <= $end && $guard < 4000; $day = $day->addDay(), $guard++) {
            $t = $totals->get($day->toDateString());
            $rows[] = ['date' => $day->toDateString(), 'payments' => (int) ($t->payments ?? 0), 'amount' => (float) ($t->amount ?? 0)];
        }

        return response()->json($rows);
    }

    /** How customers buy in the period: visits, busy times, spending and regulars (see MpesaInsights). */
    public function insights(Request $r, MpesaInsights $insights): JsonResponse
    {
        if (Access::level($r->user(), self::SECTION) === 'none') {
            return $this->deny('Your role cannot see this page.');
        }
        $data = $r->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        return response()->json($insights->build($data['from'] ?? null, $data['to'] ?? null));
    }

    /**
     * Saves the transactions on the statement's Merchant Account sheet; transactions already saved are skipped.
     * The password typed on the M-Pesa page opens the statement (the last one used when none is typed),
     * and is remembered for next time once it has opened a password-protected statement.
     */
    public function upload(Request $r, MpesaStatement $statement): JsonResponse
    {
        if (Access::level($r->user(), self::SECTION) !== 'add') {
            return $this->deny('Your role cannot add or change records on this page.');
        }
        $data = $r->validate([
            'file' => ['required', 'file', 'max:20480'],
            'password' => ['nullable', 'string', 'max:255'],
        ]);
        $bytes = (string) file_get_contents($r->file('file')->getRealPath());
        $password = trim((string) ($data['password'] ?? '')) ?: $this->lastPassword();

        try {
            $transactions = $statement->read($bytes, $password);
        } catch (RuntimeException $e) {
            return response()->json(['message' => __($e->getMessage()), 'code' => 'invalid_argument'], 422);
        }
        if (EncryptedWorkbook::isEncrypted($bytes) && $password !== $this->lastPassword()) {
            app(DocumentStore::class)->set('settings', 'mpesa', ['password' => $password, 'at' => (int) floor(microtime(true) * 1000)]);
        }

        $now = (int) floor(microtime(true) * 1000);
        $by = $r->user()->name;
        $added = 0;
        DB::transaction(function () use ($transactions, $now, $by, &$added) {
            foreach (array_chunk($transactions, 500) as $chunk) {
                $added += DB::table('mpesa_transactions')->insertOrIgnore(array_map(fn ($t) => [
                    'id' => DocumentStore::newId(),
                    'receipt_no' => mb_substr($t['receiptNo'], 0, 40),
                    'completion_time' => $t['completionTime'],
                    'details' => mb_substr($t['details'], 0, 255) ?: null,
                    'transaction_status' => mb_substr($t['transactionStatus'], 0, 60) ?: null,
                    'paid_in' => $t['paidIn'],
                    'withdrawn' => $t['withdrawn'],
                    'transaction_type' => mb_substr($t['transactionType'], 0, 120) ?: null,
                    'entered_by' => $by,
                    'at' => $now,
                ], $chunk));
            }
        });

        return response()->json([
            'found' => count($transactions),
            'added' => $added,
            'skipped' => count($transactions) - $added,
        ]);
    }

    /** The password that last opened a statement, or the usual one. */
    private function lastPassword(): string
    {
        $saved = json_decode((string) DB::table('settings')->where('id', 'mpesa')->value('value'), true);
        $password = is_array($saved) ? trim((string) ($saved['password'] ?? '')) : '';

        return $password !== '' ? $password : MpesaStatement::DEFAULT_PASSWORD;
    }
}
