<?php

namespace App\Http\Controllers\Api\V1;

use App\Support\Collections;
use App\Support\LiveSales;
use App\Support\SlaughterFees;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Slaughter: one record per animal, taken from a delivery. Limits come from the animal type. */
class SlaughterController extends ApiController
{
    /** Message when a fee is charged but its provider was not chosen. */
    private const CHOOSE = [
        'owner' => 'Choose the slaughter owner.',
        'slaughter' => 'Choose the slaughter guy.',
        'vet' => 'Choose the vet.',
    ];

    public function index(Request $r): JsonResponse
    {
        $this->mustView($r, 'slau');

        return response()->json($this->onDate('slaughters', $this->workDate($r)));
    }

    /**
     * Animals from deliveries. Without a search, only those waiting for slaughter;
     * with ?q= (part of a tag), every match with its status, so staff can see why one is not offered.
     */
    public function animals(Request $r): JsonResponse
    {
        $this->mustView($r, 'slau');
        $q = Str::lower(trim((string) $r->query('q', '')));
        $done = DB::table('slaughters')->get(['lot_id', 'goat_index', 'condemned'])
            ->mapWithKeys(fn ($s) => [$s->lot_id.':'.$s->goat_index => (bool) $s->condemned]);
        $lots = $this->store->table('lots')->orderBy('date')->orderBy('at')->get();
        $sold = app(LiveSales::class)->soldFrom($lots->pluck('id')->all());

        $out = [];
        foreach ($lots as $row) {
            $lot = $this->store->toDoc('lots', (array) $row);
            foreach ($lot['weights'] ?? [] as $i => $weight) {
                $tag = (string) ($lot['tags'][$i] ?? $lot['code'].'-'.($i + 1));
                if ($q !== '' && ! str_contains(Str::lower($tag), $q)) {
                    continue;
                }
                $key = $lot['id'].':'.$i;
                $status = match (true) {
                    $done->has($key) => $done[$key] ? 'condemned' : 'slaughtered',
                    isset($sold[$lot['id']][$i]) => 'sold',
                    default => $lot['conds'][$i] ?? 'fit',
                };
                if ($q === '' && $status !== 'fit') {
                    continue;
                }
                $out[] = [
                    'lot' => $lot['id'],
                    'idx' => $i,
                    'animal' => $lot['animal'],
                    'tag' => $tag,
                    'gender' => $lot['genders'][$i] ?? null,
                    'liveKg' => (float) $weight,
                    'lotCode' => $lot['code'],
                    'supplier' => $lot['supplier'],
                    'received' => $lot['date'],
                    'status' => $status,
                ];
            }
        }

        return response()->json($q === '' ? $out : array_slice($out, 0, 50));
    }

    public function store(Request $r): JsonResponse
    {
        $this->mustWrite($r, 'slaughters');
        $data = $r->validate([
            'date' => $this->dateRule(),
            'lot' => ['required', 'string', 'max:40'],
            'idx' => ['required', 'integer', 'min:0'],
            'liveKg' => ['nullable', 'numeric', 'gt:0', 'max:2000'],
            'condemned' => ['boolean'],
            'carcassKg' => ['nullable', 'numeric', 'min:0'],
            'tripeKg' => ['nullable', 'numeric', 'min:0'],
            'coldRoom' => ['nullable', 'string', 'max:40'],
            'owner' => ['nullable', 'string', 'max:40'],
            'slaughterer' => ['nullable', 'string', 'max:40'],
            'vet' => ['nullable', 'string', 'max:40'],
        ]);
        $lot = $this->store->find('lots', $data['lot']);
        $i = (int) $data['idx'];
        if (! $lot || ! array_key_exists($i, $lot['weights'] ?? [])) {
            return $this->fail('That animal was not found in the delivery.', 404, 'not_found');
        }
        if (app(LiveSales::class)->isSold($lot['id'], $i)) {
            return $this->fail('This animal was sold alive, so it cannot be slaughtered.', 422, 'invalid_argument');
        }
        if (($lot['conds'][$i] ?? 'fit') !== 'fit') {
            return $this->fail('This animal is not cleared for slaughter.', 422, 'invalid_argument');
        }
        $animal = $lot['animal'] ?: Collections::DEFAULT_ANIMAL;
        $type = $this->store->find('animals', $animal);
        $maxPct = (float) ($type['carcassPct'] ?? 60);
        $maxTripe = $type['tripeMax'] ?? null;
        $minLive = (float) ($type['minLive'] ?? 0);

        $condemned = (bool) ($data['condemned'] ?? false);
        $live = (float) ($data['liveKg'] ?? $lot['weights'][$i]);
        if ($minLive > 0 && $live < $minLive) {
            return $this->fail(__(':animal must weigh at least :min kg live to be slaughtered (this one is :kg kg).', [
                'animal' => __($type['name'] ?? 'Goat'), 'min' => $this->pct($minLive), 'kg' => $this->pct($live),
            ]), 422, 'invalid_argument');
        }
        $carcass = $condemned ? 0.0 : (float) ($data['carcassKg'] ?? 0);
        $tripe = $condemned ? 0.0 : (float) ($data['tripeKg'] ?? -1);
        $room = $condemned ? '' : (string) ($data['coldRoom'] ?? '');
        if (! $condemned) {
            if ($carcass <= 0) {
                return $this->fail('Enter the carcass weight.', 422, 'invalid_argument');
            }
            if ($carcass > $live * $maxPct / 100) {
                return $this->fail(__('Carcass weight cannot be more than :pct% of the live weight (:kg kg).', ['pct' => $this->pct($maxPct), 'kg' => number_format($live * $maxPct / 100, 1)]), 422, 'invalid_argument');
            }
            if ($tripe < 0) {
                return $this->fail('Enter the tripe (Matumbo) weight.', 422, 'invalid_argument');
            }
            if ($maxTripe !== null && $tripe > $maxTripe) {
                return $this->fail(__('Tripe (Matumbo) weight must be between 0 and :kg kg.', ['kg' => $this->pct((float) $maxTripe)]), 422, 'invalid_argument');
            }
            if ($room === '' || ! $this->store->find('coldrooms', $room)) {
                return $this->fail('Choose the cold room.', 422, 'invalid_argument');
            }
        }

        // Whoever did the work is owed the fee of this animal type (see SlaughterFees).
        $providers = [];
        foreach (SlaughterFees::KINDS as $kind => [$rateField, $field]) {
            $id = (string) ($data[$field] ?? '');
            if ((float) ($type[$rateField] ?? 0) > 0) {
                $p = $id !== '' ? $this->store->find('providers', $id) : null;
                if (! $p || $p['role'] !== $kind || ! $p['active']) {
                    return $this->fail(self::CHOOSE[$kind], 422, 'invalid_argument');
                }
            }
            $providers[$field] = $id;
        }

        // The claim record ("goatclaims") predates animal types; it works the same for every animal.
        $claimId = $lot['id'].'_'.$i;
        $isRecorded = fn () => DB::table('slaughters')->where('lot_id', $lot['id'])->where('goat_index', $i)->exists();
        if (! $this->store->acquire('goatclaims', $claimId, 'api-'.$r->user()->id.'-'.Str::random(8), 15000)) {
            return $this->fail('Someone else is recording this animal right now. Check the slaughter list in a moment.', 409, 'conflict');
        }
        if ($isRecorded()) {
            return $this->fail('This animal has already been recorded as slaughtered.', 409, 'conflict');
        }
        $claim = $this->store->find('goatclaims', $claimId);
        if ($claim && $claim['claimed'] && $this->now() - $claim['at'] < 60000) {
            return $this->fail('This animal has just been recorded on another device.', 409, 'conflict');
        }
        $this->store->update('goatclaims', $claimId, ['claimed' => true, 'by' => $r->user()->name, 'at' => $this->now()]);

        $id = $this->store->add('slaughters', [
            'animal' => $animal,
            'date' => $data['date'] ?? $this->workDate($r),
            'lot' => $lot['id'],
            'idx' => $i,
            'tag' => (string) ($lot['tags'][$i] ?? $lot['code'].'-'.($i + 1)),
            'liveKg' => $live,
            'carcassKg' => $carcass,
            'tripeKg' => $tripe,
            'condemned' => $condemned,
            'cr' => $room,
            ...$providers,
            'by' => $r->user()->name,
            'at' => $this->now(),
        ]);

        return response()->json($this->store->find('slaughters', $id), 201);
    }

    /** A limit as people write it: 60, 62.5. */
    private function pct(float $v): string
    {
        return rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.');
    }
}
