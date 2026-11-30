<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Support\Access;
use App\Support\DocumentStore;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** Shared helpers for the Android app's endpoints. Errors use the same {message, code} shape as the web API. */
abstract class ApiController extends Controller
{
    public function __construct(protected DocumentStore $store) {}

    /** An error in the person's language; $params fill :placeholders in $message. */
    protected function fail(string $message, int $status, string $code, array $params = []): JsonResponse
    {
        return response()->json(['message' => __($message, $params), 'code' => $code], $status);
    }

    /** Stop with an error response. */
    protected function abortWith(string $message, int $status = 422, string $code = 'invalid_argument'): never
    {
        throw new HttpResponseException($this->fail($message, $status, $code));
    }

    /** The person must be able to see the page (section). */
    protected function mustView(Request $r, string $section): void
    {
        if (Access::level($r->user(), $section) === 'none') {
            $this->abortWith('Your role cannot see this page.', 403, 'permission_denied');
        }
    }

    /** The person must be able to add (or, with $change, edit or remove) records of the collection. */
    protected function mustWrite(Request $r, string $collection, bool $change = false): void
    {
        if ($why = Access::denyWrite($r->user(), $collection, $change)) {
            $this->abortWith($why, 403, 'permission_denied');
        }
    }

    /**
     * Latest date a record may carry. Phones send their own local date and the server runs on UTC,
     * so allow up to UTC+14 rather than rejecting a correct date from a device ahead of UTC.
     */
    protected function latestDate(): string
    {
        return Carbon::now('UTC')->addHours(14)->toDateString();
    }

    /** Validation rule for an optional working date. */
    protected function dateRule(): array
    {
        return ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.$this->latestDate()];
    }

    /** The working date from the query or body, defaulting to today. */
    protected function workDate(Request $r): string
    {
        $d = (string) $r->input('date', '');
        if ($d === '') {
            return Carbon::now('UTC')->toDateString();
        }
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) {
            $this->abortWith('The date must look like 2026-01-31.');
        }

        return $d;
    }

    protected function now(): int
    {
        return (int) floor(microtime(true) * 1000);
    }

    /**
     * Records of a collection on one date, newest first, in the page's field names.
     *
     * @return list<array<string, mixed>>
     */
    protected function onDate(string $collection, string $date): array
    {
        return $this->store->table($collection)->where('date', $date)->orderByDesc('at')->get()
            ->map(fn ($row) => $this->store->toDoc($collection, (array) $row))->values()->all();
    }
}
