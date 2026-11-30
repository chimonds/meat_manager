<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Slaughter fees. Each slaughtered animal owes three fixed fees, set per animal type:
 * the slaughter owner, the slaughter guy and the vet. Fees are created when the slaughter is
 * recorded, at that day's rates, and are later paid to each provider in batches.
 * Condemned animals are charged too: the work was done.
 */
class SlaughterFees
{
    /** Fee kind => [rate field on the animal type, provider field on the slaughter]. */
    public const KINDS = [
        'owner' => ['feeOwner', 'owner'],
        'slaughter' => ['feeSlaughter', 'slaughterer'],
        'vet' => ['feeVet', 'vet'],
    ];

    public function __construct(private DocumentStore $store) {}

    /** Creates the fees of a newly recorded slaughter. */
    public function created(string $slaughterId): void
    {
        $s = $this->store->find('slaughters', $slaughterId);
        if (! $s) {
            return;
        }
        $type = $this->store->find('animals', $s['animal']) ?? [];
        $now = (int) floor(microtime(true) * 1000);
        $made = false;
        foreach (self::KINDS as $kind => [$rateField, $providerField]) {
            $rate = (float) ($type[$rateField] ?? 0);
            if ($rate <= 0 || DB::table('slaughter_fees')->where('slaughter_id', $slaughterId)->where('kind', $kind)->exists()) {
                continue;
            }
            DB::table('slaughter_fees')->insert([
                'id' => DocumentStore::newId(),
                'slaughter_id' => $slaughterId,
                'date' => $s['date'] ?: null,
                'animal' => $s['animal'],
                'kind' => $kind,
                'provider_id' => $s[$providerField] ?: null,
                'amount' => $rate,
                'entered_by' => $s['by'] ?: null,
                'at' => $now,
            ]);
            $made = true;
        }
        if ($made) {
            $this->store->bump('slfees');
        }
    }

    /**
     * Follows an edited slaughter: unpaid fees take its date and providers. Amounts stay at the
     * rate of the day of slaughter. Slaughters from before fees existed get none.
     */
    public function changed(string $slaughterId): void
    {
        $s = $this->store->find('slaughters', $slaughterId);
        if (! $s) {
            return;
        }
        $changed = 0;
        foreach (self::KINDS as $kind => [, $providerField]) {
            $changed += DB::table('slaughter_fees')
                ->where('slaughter_id', $slaughterId)->where('kind', $kind)->whereNull('payment_id')
                ->update(['date' => $s['date'] ?: null, 'provider_id' => $s[$providerField] ?: null]);
        }
        if ($changed) {
            $this->store->bump('slfees');
        }
    }

    /** A removed slaughter takes its unpaid fees with it (paid ones block removal, see hasPaid). */
    public function removed(string $slaughterId): void
    {
        if (DB::table('slaughter_fees')->where('slaughter_id', $slaughterId)->whereNull('payment_id')->delete()) {
            $this->store->bump('slfees');
        }
    }

    public function hasPaid(string $slaughterId): bool
    {
        return DB::table('slaughter_fees')->where('slaughter_id', $slaughterId)->whereNotNull('payment_id')->exists();
    }

    /**
     * Pays a provider for the given unpaid fees with one payment. Returns the payment id,
     * or an error message when a fee is not this provider's or is already paid.
     *
     * @param  list<string>  $feeIds
     * @param  array{date: string, method: string, note: string, by: string}  $details
     */
    public function pay(string $providerId, array $feeIds, array $details): string|array
    {
        return DB::transaction(function () use ($providerId, $feeIds, $details) {
            $fees = DB::table('slaughter_fees')->whereIn('id', $feeIds)->lockForUpdate()->get();
            if ($fees->count() !== count(array_unique($feeIds))) {
                return ['error' => 'Some of these fees no longer exist. Reload and try again.'];
            }
            if ($fees->contains(fn ($f) => $f->provider_id !== $providerId)) {
                return ['error' => 'Some of these fees belong to another provider.'];
            }
            if ($fees->contains(fn ($f) => $f->payment_id !== null)) {
                return ['error' => 'Some of these fees have already been paid. Reload and try again.'];
            }
            $id = DocumentStore::newId();
            DB::table('fee_payments')->insert([
                'id' => $id,
                'provider_id' => $providerId,
                'date' => $details['date'],
                'amount' => round($fees->sum(fn ($f) => (float) $f->amount), 2),
                'method' => $details['method'],
                'note' => $details['note'] !== '' ? $details['note'] : null,
                'entered_by' => $details['by'],
                'at' => (int) floor(microtime(true) * 1000),
            ]);
            DB::table('slaughter_fees')->whereIn('id', $feeIds)->update(['payment_id' => $id]);
            $this->store->bump('slfees');
            $this->store->bump('feepays');

            return $id;
        });
    }

    /** Undoes a payment: its fees become unpaid again. */
    public function undo(string $paymentId): bool
    {
        return DB::transaction(function () use ($paymentId) {
            if (! DB::table('fee_payments')->where('id', $paymentId)->lockForUpdate()->exists()) {
                return false;
            }
            DB::table('slaughter_fees')->where('payment_id', $paymentId)->update(['payment_id' => null]);
            DB::table('fee_payments')->where('id', $paymentId)->delete();
            $this->store->bump('slfees');
            $this->store->bump('feepays');

            return true;
        });
    }

    /**
     * What each provider is owed (unpaid fees), by provider id.
     *
     * @return array<string, float>
     */
    public function owed(): array
    {
        return DB::table('slaughter_fees')->whereNull('payment_id')->whereNotNull('provider_id')
            ->groupBy('provider_id')->selectRaw('provider_id, SUM(amount) AS owed')
            ->pluck('owed', 'provider_id')->map(fn ($v) => round((float) $v, 2))->all();
    }
}
