<?php

namespace App\Http\Controllers\Api\V1;

use App\Support\Access;
use App\Support\LiveSales;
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
        $lots = $this->onDate('lots', $this->workDate($r));
        $slaughters = DB::table('slaughters')->whereIn('lot_id', array_column($lots, 'id'))
            ->get(['lot_id', 'goat_index', 'date', 'carcass_kg', 'condemned'])->groupBy('lot_id');

        $sold = app(LiveSales::class)->soldFrom(array_column($lots, 'id'));

        // Each delivery with its animals and what became of them.
        return response()->json(array_map(fn ($lot) => [...$lot, 'animals' => $this->animalsOf($lot, $slaughters[$lot['id']] ?? collect(), $sold[$lot['id']] ?? [])], $lots));
    }

    /**
     * The animals of a delivery: tag, live weight, gender, condition, and whether each was slaughtered or sold alive.
     *
     * @param  array<int, string>  $sold  position => date sold alive
     * @return list<array{idx: int, tag: string, weight: float, gender: ?string, condition: string, status: string, slaughterDate: ?string, carcassKg: ?float}>
     */
    private function animalsOf(array $lot, $slaughters, array $sold = []): array
    {
        $done = collect($slaughters)->keyBy('goat_index');
        $out = [];
        foreach ($lot['weights'] ?? [] as $i => $w) {
            $s = $done[$i] ?? null;
            $out[] = [
                'idx' => $i,
                'tag' => (string) ($lot['tags'][$i] ?? $lot['code'].'-'.($i + 1)),
                'weight' => (float) $w,
                'gender' => $lot['genders'][$i] ?? null,
                'condition' => $lot['conds'][$i] ?? 'fit',
                'status' => $s ? ($s->condemned ? 'condemned' : 'slaughtered') : (isset($sold[$i]) ? 'sold' : 'waiting'),
                'slaughterDate' => $s ? substr((string) $s->date, 0, 10) : ($sold[$i] ?? null),
                'carcassKg' => $s && ! $s->condemned ? (float) $s->carcass_kg : null,
            ];
        }

        return $out;
    }

    /** Claim records of a delivery's animals, named "<delivery id>_<position>". */
    private function claimsOf(string $lotId, int $animals)
    {
        return DB::table('goat_claims')->whereIn('id', array_map(fn ($i) => $lotId.'_'.$i, range(0, max(0, $animals - 1))));
    }

    /**
     * Edits a delivery: date, supplier, cost, and its animals. Animals already slaughtered or sold
     * alive stay as they are (their tag and weight are in the slaughter record or the sale); the others
     * can be changed or removed, and new ones are added at the end. Slaughter records and live sales
     * follow when animals move up.
     */
    public function update(Request $r, string $id): JsonResponse
    {
        $this->mustWrite($r, 'lots', true);
        $data = $r->validate([
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$this->latestDate()],
            'supplier' => ['required', 'string', 'max:160'],
            'cost' => ['nullable', 'numeric', 'min:0'],
            'animals' => ['required', 'array', 'min:1', 'max:500'],
            'animals.*.idx' => ['nullable', 'integer', 'min:0'],
            'animals.*.tag' => ['required', 'string', 'max:60', 'distinct:ignore_case'],
            'animals.*.weight' => ['required', 'numeric', 'gt:0', 'max:2000'],
            'animals.*.gender' => ['required', 'in:M,F'],
            'animals.*.condition' => ['required', 'in:'.implode(',', self::CONDITIONS)],
        ], [
            'animals.*.tag.distinct' => __('Tag :input is entered twice in this delivery.'),
        ]);

        return Cache::lock('deliveries', 10)->block(5, function () use ($r, $id, $data) {
            $lot = $this->store->find('lots', $id);
            if (! $lot) {
                return $this->fail('That delivery no longer exists.', 404, 'not_found');
            }
            $slaughtered = DB::table('slaughters')->where('lot_id', $id)->pluck('goat_index')->map(fn ($i) => (int) $i)->all();
            // A locked animal with no slaughter record yet is being recorded on another device right now.
            // (The lock stays for a few seconds after a slaughter is saved; that one is finished.)
            $locked = $this->claimsOf($id, count($lot['weights'] ?? []))->where('lease_expires', '>', $this->now())->pluck('id')
                ->map(fn ($c) => (int) Str::afterLast($c, '_'));
            if ($locked->diff($slaughtered)->isNotEmpty()) {
                return $this->fail('Someone is recording a slaughter from this delivery right now. Try again in a moment.', 409, 'conflict');
            }
            $count = count($lot['weights'] ?? []);

            // Animals sent back with their position (kept) and without (new).
            $kept = [];
            $new = [];
            foreach ($data['animals'] as $a) {
                $a['tag'] = trim($a['tag']);
                if (isset($a['idx'])) {
                    if ($a['idx'] >= $count || isset($kept[$a['idx']])) {
                        return $this->fail('The animals of this delivery have changed. Reload and try again.', 409, 'conflict');
                    }
                    $kept[$a['idx']] = $a;
                } else {
                    $new[] = $a;
                }
            }
            $sold = array_keys(app(LiveSales::class)->soldFromLot($id));
            foreach ([...$slaughtered, ...$sold] as $i) {
                $tag = (string) ($lot['tags'][$i] ?? $lot['code'].'-'.($i + 1));
                if (! isset($kept[$i])) {
                    return in_array($i, $slaughtered, true)
                        ? $this->fail('Animal :tag was already slaughtered, so it cannot be removed.', 422, 'invalid_argument', ['tag' => $tag])
                        : $this->fail('Animal :tag was sold alive, so it cannot be removed.', 422, 'invalid_argument', ['tag' => $tag]);
                }
                // Slaughtered and sold animals stay as recorded.
                $kept[$i] = ['idx' => $i, 'tag' => $tag, 'weight' => (float) $lot['weights'][$i],
                    'gender' => $lot['genders'][$i] ?? 'M', 'condition' => $lot['conds'][$i] ?? 'fit'];
            }
            ksort($kept);
            $herd = [...array_values($kept), ...$new];

            // Tags must stay unique across every delivery.
            $own = array_fill_keys(array_map(fn ($t) => Str::lower((string) $t), $lot['tags'] ?? []), true);
            $used = array_diff_key($this->usedTags(), $own);
            foreach ($herd as $a) {
                if (isset($used[Str::lower($a['tag'])])) {
                    return $this->fail('Tag :tag is already used by another animal. Tags must be unique.', 422, 'invalid_argument', ['tag' => $a['tag']]);
                }
            }

            $supplier = trim($data['supplier']);
            $known = collect($this->store->all('suppliers'))->contains(fn ($s) => Str::lower($s['name']) === Str::lower($supplier));

            DB::transaction(function () use ($r, $id, $data, $herd, $kept, $supplier, $known, $count) {
                if (! $known && ! Access::denyWrite($r->user(), 'suppliers', false)) {
                    $this->store->add('suppliers', ['name' => $supplier, 'at' => $this->now()]);
                }
                // Slaughter records and live sales point at an animal by its position: move them with it.
                // Positions only move up (to a smaller number), and each is free by then.
                $pos = 0;
                foreach (array_keys($kept) as $old) {
                    if ($old !== $pos) {
                        DB::table('slaughters')->where('lot_id', $id)->where('goat_index', $old)->update(['goat_index' => $pos]);
                    }
                    $pos++;
                }
                app(LiveSales::class)->renumber($id, array_flip(array_keys($kept)));
                $this->store->bump('sales');
                $this->claimsOf($id, max($count, count($herd)))->delete();
                $this->store->update('lots', $id, [
                    'date' => $data['date'],
                    'supplier' => $supplier,
                    'cost' => (float) ($data['cost'] ?? 0),
                    'count' => count($herd),
                    'liveKg' => round(array_sum(array_column($herd, 'weight')), 3),
                    'weights' => array_map(fn ($a) => (float) $a['weight'], $herd),
                    'tags' => array_column($herd, 'tag'),
                    'genders' => array_column($herd, 'gender'),
                    'conds' => array_column($herd, 'condition'),
                ]);
                $this->store->bump('slaughters');
            });

            $lot = $this->store->find('lots', $id);
            $slaughters = DB::table('slaughters')->where('lot_id', $id)->get(['lot_id', 'goat_index', 'date', 'carcass_kg', 'condemned']);

            return response()->json([...$lot, 'animals' => $this->animalsOf($lot, $slaughters, app(LiveSales::class)->soldFromLot($id))]);
        });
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
