<?php

namespace App\Http\Controllers\Api\V1;

use App\Support\Access;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Receiving: deliveries ("lots") of live animals, each delivery of one animal type. */
class DeliveryController extends ApiController
{
    public const CONDITIONS = ['fit', 'recovering', 'sick'];

    public function index(Request $r): JsonResponse
    {
        $this->mustView($r, 'recv');

        return response()->json($this->onDate('lots', $this->workDate($r)));
    }

    public function store(Request $r): JsonResponse
    {
        $this->mustWrite($r, 'lots');
        $data = $r->validate([
            'date' => $this->dateRule(),
            'animal' => ['required', 'string', 'max:40'],
            'supplier' => ['required', 'string', 'max:160'],
            'cost' => ['nullable', 'numeric', 'min:0'],
            'animals' => ['required', 'array', 'min:1', 'max:500'],
            'animals.*.tag' => ['required', 'string', 'max:60', 'distinct:ignore_case'],
            'animals.*.weight' => ['required', 'numeric', 'gt:0', 'max:2000'],
            'animals.*.gender' => ['required', 'in:M,F'],
            'animals.*.condition' => ['required', 'in:'.implode(',', self::CONDITIONS)],
        ], [
            'animals.*.tag.distinct' => __('Tag :input is entered twice in this delivery.'),
        ]);
        if (! $this->store->find('animals', $data['animal'])) {
            return $this->fail('Choose the animal type.', 422, 'invalid_argument');
        }
        $date = $data['date'] ?? $this->workDate($r);
        $supplier = trim($data['supplier']);
        $herd = collect($data['animals'])->map(fn ($g) => [...$g, 'tag' => trim($g['tag'])]);

        // One delivery at a time, so two phones cannot take the same tag or lot code.
        return Cache::lock('deliveries', 10)->block(5, function () use ($r, $date, $supplier, $herd, $data) {
            $used = $this->usedTags();
            $taken = $herd->first(fn ($g) => isset($used[Str::lower($g['tag'])]));
            if ($taken) {
                return $this->fail(__('Tag :tag is already used by another animal. Tags must be unique.', ['tag' => $taken['tag']]), 422, 'invalid_argument');
            }

            $known = collect($this->store->all('suppliers'))->contains(fn ($s) => Str::lower($s['name']) === Str::lower($supplier));
            if (! $known && ! Access::denyWrite($r->user(), 'suppliers', false)) {
                $this->store->add('suppliers', ['name' => $supplier, 'at' => $this->now()]);
            }

            $id = $this->store->add('lots', [
                'animal' => $data['animal'],
                'date' => $date,
                'code' => $this->nextCode($date),
                'supplier' => $supplier,
                'count' => $herd->count(),
                'liveKg' => round($herd->sum('weight'), 3),
                'cost' => (float) ($data['cost'] ?? 0),
                'weights' => $herd->pluck('weight')->map(fn ($w) => (float) $w)->all(),
                'tags' => $herd->pluck('tag')->all(),
                'genders' => $herd->pluck('gender')->all(),
                'conds' => $herd->pluck('condition')->all(),
                'by' => $r->user()->name,
                'at' => $this->now(),
            ]);

            return response()->json($this->store->find('lots', $id), 201);
        });
    }

    /**
     * Every tag already given to a goat, lower-cased.
     *
     * @return array<string, true>
     */
    private function usedTags(): array
    {
        $used = [];
        foreach (DB::table('lots')->pluck('tags') as $json) {
            foreach (json_decode($json ?? '[]', true) ?: [] as $t) {
                $used[Str::lower((string) $t)] = true;
            }
        }

        return $used;
    }

    /** Lot code as the page makes it: L + MMDD + "-" + the day's next number. */
    private function nextCode(string $date): string
    {
        $n = DB::table('lots')->where('date', $date)->pluck('code')
            ->map(fn ($c) => (int) Str::afterLast((string) $c, '-'))->max() ?? 0;

        return 'L'.str_replace('-', '', substr($date, 5)).'-'.($n + 1);
    }
}
