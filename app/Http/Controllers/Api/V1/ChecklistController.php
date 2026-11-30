<?php

namespace App\Http\Controllers\Api\V1;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The daily checklist: items, and which were ticked on a date. */
class ChecklistController extends ApiController
{
    /** Order the page shows the groups in. */
    private const WHEN = ['Morning', 'During the day', 'Closing', 'Anytime'];

    public function index(Request $r): JsonResponse
    {
        $this->mustView($r, 'chk');
        $date = $this->workDate($r);
        $done = collect($this->onDate('checkdone', $date))->keyBy('item');
        $rank = fn (string $when) => ($i = array_search($when, self::WHEN, true)) === false ? -1 : $i;

        $items = collect($this->store->all('checkitems'))
            ->sort(fn ($a, $b) => [$rank($a['when']), $a['at']] <=> [$rank($b['when']), $b['at']])
            ->map(fn ($it) => [
                'id' => $it['id'],
                'name' => $it['name'],
                'when' => $it['when'] ?: 'Anytime',
                'doneBy' => $done[$it['id']]['by'] ?? null,
                'doneAt' => $done[$it['id']]['at'] ?? null,
            ])->values();

        return response()->json(['date' => $date, 'items' => $items]);
    }

    public function tick(Request $r, string $date, string $item): JsonResponse
    {
        $this->mustWrite($r, 'checkdone', true);
        $this->validateDay($date, $item);
        $this->store->set('checkdone', $date.'_'.$item, ['date' => $date, 'item' => $item, 'by' => $r->user()->name, 'at' => $this->now()]);

        return response()->json(['ok' => true]);
    }

    public function untick(Request $r, string $date, string $item): JsonResponse
    {
        $this->mustWrite($r, 'checkdone', true);
        $this->validateDay($date, $item);
        $this->store->delete('checkdone', $date.'_'.$item);

        return response()->json(['ok' => true]);
    }

    private function validateDay(string $date, string $item): void
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $date > $this->latestDate()) {
            $this->abortWith('Choose a date that is not in the future.');
        }
        if (! $this->store->find('checkitems', $item)) {
            $this->abortWith('That checklist item no longer exists.', 404, 'not_found');
        }
    }
}
