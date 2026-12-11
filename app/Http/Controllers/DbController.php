<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Access;
use App\Support\Collections;
use App\Support\DocumentStore;
use App\Support\SlaughterFees;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The data API behind the Butchery log screens. Paths mirror the page's
 * storage calls: /api/db/{collection} and /api/db/{collection}/{id}.
 *
 * Two collections are not tables of their own but views of the users table:
 * "staff" (each person's role) and "staffseen" (when each person last opened the app).
 */
class DbController extends Controller
{
    public function __construct(private DocumentStore $store) {}

    private function fail(string $msg, int $status, string $code): JsonResponse
    {
        return response()->json(['message' => __($msg), 'code' => $code], $status);
    }

    private function now(): int
    {
        return (int) floor(microtime(true) * 1000);
    }

    private function known(string $col): bool
    {
        return Collections::has($col) || in_array($col, ['staff', 'staffseen'], true);
    }

    private function readGuard(Request $r, string $col): ?JsonResponse
    {
        if (! $this->known($col)) {
            return $this->fail('Unknown collection.', 404, 'not_found');
        }
        // Everyone signed in may read the role set-up (roles, who has which role, the default role),
        // so the page can work out what to show them, even when that is nothing.
        if (! in_array($col, ['settings', 'staff', 'roles'], true) && ! Access::canRead($r->user())) {
            return $this->fail('Your account has no access to any page.', 403, 'permission_denied');
        }

        return null;
    }

    private function writeGuard(Request $r, string $col, bool $change): ?JsonResponse
    {
        if (! Collections::has($col)) {
            return $this->fail('Unknown collection.', 404, 'not_found');
        }
        $why = Access::denyWrite($r->user(), $col, $change);

        return $why ? $this->fail($why, 403, 'permission_denied') : null;
    }

    private function body(Request $r): array
    {
        $d = $r->json()->all();

        return is_array($d) ? $d : [];
    }

    public function versions(Request $r): JsonResponse
    {
        return response()->json(Access::canRead($r->user()) ? $this->store->versions() : []);
    }

    public function index(Request $r, string $col): JsonResponse
    {
        if ($g = $this->readGuard($r, $col)) {
            return $g;
        }
        if ($col === 'staff') {
            return response()->json(User::whereNotNull('role')->get()
                ->map(fn ($u) => ['id' => (string) $u->id, 'role' => $u->role, 'at' => (int) $u->role_at])->values());
        }
        if ($col === 'staffseen') {
            return response()->json(User::whereNotNull('last_seen_at')->get()
                ->map(fn ($u) => ['id' => (string) $u->id, 'at' => (int) $u->last_seen_at])->values());
        }

        return response()->json($this->store->all($col));
    }

    public function show(Request $r, string $col, string $id): JsonResponse
    {
        if ($g = $this->readGuard($r, $col)) {
            return $g;
        }
        if (! Collections::has($col)) {
            return response()->json(['exists' => false]);
        }
        $doc = $this->store->find($col, $id);
        if ($doc) {
            unset($doc['id']);
        }

        return response()->json(['exists' => (bool) $doc, 'data' => $doc]);
    }

    public function store(Request $r, string $col): JsonResponse
    {
        if ($g = $this->writeGuard($r, $col, false)) {
            return $g;
        }
        if ($col === 'sales' && ($g = $this->priceListGuard($r, $this->body($r), null) ?? $this->customerGuard($this->body($r), null))) {
            return $g;
        }
        $id = $this->store->add($col, $this->body($r));

        return response()->json(['id' => $id], 201);
    }

    public function put(Request $r, string $col, string $id): JsonResponse
    {
        if ($col === 'staff') {
            return $this->setRole($r, $id);
        }
        if ($col === 'staffseen') {
            return $this->markSeen($r, $id);
        }
        $existing = Collections::has($col) ? $this->store->find($col, $id) : null;
        if ($g = $this->writeGuard($r, $col, $existing !== null)) {
            return $g;
        }
        if ($col === 'sales' && ($g = $this->priceListGuard($r, $this->body($r), $existing) ?? $this->customerGuard($this->body($r), $existing))) {
            return $g;
        }
        $this->store->set($col, $id, $this->body($r));

        return response()->json(['ok' => true]);
    }

    public function patch(Request $r, string $col, string $id): JsonResponse
    {
        if ($g = $this->writeGuard($r, $col, true)) {
            return $g;
        }
        if ($col === 'sales') {
            $existing = $this->store->find($col, $id);
            if ($existing && ($g = $this->priceListGuard($r, [...$existing, ...$this->body($r)], $existing) ?? $this->customerGuard([...$existing, ...$this->body($r)], $existing))) {
                return $g;
            }
        }
        if (! $this->store->update($col, $id, $this->body($r))) {
            return $this->fail('That record no longer exists.', 400, 'invalid_argument');
        }

        return response()->json(['ok' => true]);
    }

    public function destroy(Request $r, string $col, string $id): JsonResponse
    {
        if ($g = $this->writeGuard($r, $col, true)) {
            return $g;
        }
        if ($col === 'slaughters' && app(SlaughterFees::class)->hasPaid($id)) {
            return $this->fail('Fees for this animal have already been paid, so it cannot be removed. Undo the payment first.', 400, 'failed_precondition');
        }
        if ($col === 'providers' && DB::table('slaughter_fees')->where('provider_id', $id)->exists()) {
            return $this->fail('This provider has slaughter fees, so it cannot be removed. Switch it off instead.', 400, 'failed_precondition');
        }
        if ($col === 'animals' && $this->animalInUse($id)) {
            return $this->fail('This animal type has deliveries, stock or sales, so it cannot be removed.', 400, 'failed_precondition');
        }
        $this->store->delete($col, $id);

        return response()->json(['ok' => true]);
    }

    public function acquire(Request $r, string $col, string $id): JsonResponse
    {
        if ($col !== 'goatclaims') {
            return $this->fail('Leases are only used for goat claims.', 400, 'invalid_argument');
        }
        if ($g = $this->writeGuard($r, $col, false)) {
            return $g;
        }
        $holder = (string) $r->input('holder', '');
        if ($holder === '') {
            return $this->fail('A lease needs a holder.', 400, 'invalid_argument');
        }

        return response()->json(['acquired' => $this->store->acquire($col, $id, $holder, (int) $r->input('ttlMs', 15000))]);
    }

    /**
     * A sale priced from a price list must use one the person's role allows. Animals sold
     * alive are at an agreed price, and a sale keeping the price list it already had passes.
     *
     * @param  array<string, mixed>  $sale
     * @param  array<string, mixed>|null  $existing
     */
    private function priceListGuard(Request $r, array $sale, ?array $existing): ?JsonResponse
    {
        if (($sale['item'] ?? '') === 'Live') {
            return null;
        }
        $priceList = (string) ($sale['pl'] ?? '');
        if ($existing !== null && $priceList === (string) ($existing['pl'] ?? '')) {
            return null;
        }
        if ($priceList === '') {
            return $this->fail('Choose a price list.', 422, 'invalid_argument');
        }
        if (! Access::mayUsePriceList($r->user(), $priceList)) {
            return $this->fail('Your role cannot sell with this price list.', 403, 'permission_denied');
        }

        return null;
    }

    /**
     * Nothing can be sold to a switched-off customer. A sale already theirs may still be edited.
     *
     * @param  array<string, mixed>  $sale
     * @param  array<string, mixed>|null  $existing
     */
    private function customerGuard(array $sale, ?array $existing): ?JsonResponse
    {
        $customerId = (string) ($sale['cust'] ?? '');
        if ($customerId === '' || ($existing !== null && $customerId === (string) ($existing['cust'] ?? ''))) {
            return null;
        }
        $customer = $this->store->find('customers', $customerId);
        if ($customer && ! $customer['active']) {
            return response()->json(['message' => __(':customer is switched off, so nothing can be sold to them. Switch them back on on the Customers page first.', ['customer' => $customer['name']]), 'code' => 'failed_precondition'], 422);
        }

        return null;
    }

    private function animalInUse(string $id): bool
    {
        if ($id === Collections::DEFAULT_ANIMAL) {
            return true; // Opening stock on cold rooms counts as goat.
        }
        foreach (['lots', 'slaughters', 'sales', 'stock_adjustments', 'stock_transfers'] as $table) {
            if (DB::table($table)->where('animal', $id)->exists()) {
                return true;
            }
        }

        return false;
    }

    private function setRole(Request $r, string $id): JsonResponse
    {
        if (! $r->user()->is_admin) {
            return $this->fail('Only an administrator can assign roles.', 403, 'permission_denied');
        }
        $u = User::find($id);
        if (! $u) {
            return $this->fail('That person does not exist.', 404, 'not_found');
        }
        $role = (string) $r->input('role', '');
        $valid = isset(Access::builtIn()[$role]) || DB::table('roles')->where('id', $role)->exists();
        if (! $valid) {
            return $this->fail('That role does not exist.', 422, 'invalid_argument');
        }
        $u->forceFill(['role' => $role, 'role_at' => $this->now()])->save();
        $this->store->bump('staff');

        return response()->json(['ok' => true]);
    }

    private function markSeen(Request $r, string $id): JsonResponse
    {
        if ((string) $r->user()->id !== $id) {
            return $this->fail('You can only update your own record.', 403, 'permission_denied');
        }
        $r->user()->forceFill(['last_seen_at' => $this->now()])->save();
        $this->store->bump('staffseen');

        return response()->json(['ok' => true]);
    }
}
