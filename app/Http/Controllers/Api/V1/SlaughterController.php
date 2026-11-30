<?php

namespace App\Http\Controllers\Api\V1;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Slaughter: one record per goat, taken from a delivery. */
class SlaughterController extends ApiController
{
    public function index(Request $r): JsonResponse
    {
        $this->mustView($r, 'slau');

        return response()->json($this->onDate('slaughters', $this->workDate($r)));
    }

    /**
     * Goats from deliveries. Without a search, only those waiting for slaughter;
     * with ?q= (part of a tag), every match with its status, so staff can see why one is not offered.
     */
    public function goats(Request $r): JsonResponse
    {
        $this->mustView($r, 'slau');
        $q = Str::lower(trim((string) $r->query('q', '')));
        $done = DB::table('slaughters')->get(['lot_id', 'goat_index', 'condemned'])
            ->mapWithKeys(fn ($s) => [$s->lot_id.':'.$s->goat_index => (bool) $s->condemned]);

        $out = [];
        foreach ($this->store->table('lots')->orderBy('date')->orderBy('at')->get() as $row) {
            $lot = $this->store->toDoc('lots', (array) $row);
            foreach ($lot['weights'] ?? [] as $i => $weight) {
                $tag = (string) ($lot['tags'][$i] ?? $lot['code'].'-'.($i + 1));
                if ($q !== '' && ! str_contains(Str::lower($tag), $q)) {
                    continue;
                }
                $key = $lot['id'].':'.$i;
                $status = $done->has($key) ? ($done[$key] ? 'condemned' : 'slaughtered') : ($lot['conds'][$i] ?? 'fit');
                if ($q === '' && $status !== 'fit') {
                    continue;
                }
                $out[] = [
                    'lot' => $lot['id'],
                    'idx' => $i,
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
            'liveKg' => ['nullable', 'numeric', 'gt:0', 'max:1000'],
            'condemned' => ['boolean'],
            'carcassKg' => ['nullable', 'numeric', 'min:0'],
            'tripeKg' => ['nullable', 'numeric', 'min:0', 'max:6'],
            'coldRoom' => ['nullable', 'string', 'max:40'],
        ], [
            'tripeKg.max' => 'Tripe (Matumbo) weight must be between 0 and 6 kg.',
        ]);
        $lot = $this->store->find('lots', $data['lot']);
        $i = (int) $data['idx'];
        if (! $lot || ! array_key_exists($i, $lot['weights'] ?? [])) {
            return $this->fail('That goat was not found in the delivery.', 404, 'not_found');
        }
        if (($lot['conds'][$i] ?? 'fit') !== 'fit') {
            return $this->fail('This goat is not cleared for slaughter.', 422, 'invalid_argument');
        }
        $condemned = (bool) ($data['condemned'] ?? false);
        $live = (float) ($data['liveKg'] ?? $lot['weights'][$i]);
        $carcass = $condemned ? 0.0 : (float) ($data['carcassKg'] ?? 0);
        $tripe = $condemned ? 0.0 : (float) ($data['tripeKg'] ?? -1);
        $room = $condemned ? '' : (string) ($data['coldRoom'] ?? '');
        if (! $condemned) {
            if ($carcass <= 0) {
                return $this->fail('Enter the carcass weight.', 422, 'invalid_argument');
            }
            if ($carcass > $live * 0.6) {
                return $this->fail('Carcass weight cannot be more than 60% of the live weight ('.number_format($live * 0.6, 1).' kg).', 422, 'invalid_argument');
            }
            if ($tripe < 0) {
                return $this->fail('Enter the tripe (Matumbo) weight.', 422, 'invalid_argument');
            }
            if ($room === '' || ! $this->store->find('coldrooms', $room)) {
                return $this->fail('Choose the cold room.', 422, 'invalid_argument');
            }
        }

        $claimId = $lot['id'].'_'.$i;
        $isRecorded = fn () => DB::table('slaughters')->where('lot_id', $lot['id'])->where('goat_index', $i)->exists();
        if (! $this->store->acquire('goatclaims', $claimId, 'api-'.$r->user()->id.'-'.Str::random(8), 15000)) {
            return $this->fail('Someone else is recording this goat right now. Check the slaughter list in a moment.', 409, 'conflict');
        }
        if ($isRecorded()) {
            return $this->fail('This goat has already been recorded as slaughtered.', 409, 'conflict');
        }
        $claim = $this->store->find('goatclaims', $claimId);
        if ($claim && $claim['claimed'] && $this->now() - $claim['at'] < 60000) {
            return $this->fail('This goat has just been recorded on another device.', 409, 'conflict');
        }
        $this->store->update('goatclaims', $claimId, ['claimed' => true, 'by' => $r->user()->name, 'at' => $this->now()]);

        $id = $this->store->add('slaughters', [
            'date' => $data['date'] ?? $this->workDate($r),
            'lot' => $lot['id'],
            'idx' => $i,
            'tag' => (string) ($lot['tags'][$i] ?? $lot['code'].'-'.($i + 1)),
            'liveKg' => $live,
            'carcassKg' => $carcass,
            'tripeKg' => $tripe,
            'condemned' => $condemned,
            'cr' => $room,
            'by' => $r->user()->name,
            'at' => $this->now(),
        ]);

        return response()->json($this->store->find('slaughters', $id), 201);
    }
}
