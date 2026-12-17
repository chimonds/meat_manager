<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Reads and writes Butchery log records in their MariaDB tables, in the same
 * shape the screens use (field names such as liveKg, cust, cr), so the
 * original page code works unchanged.
 */
class DocumentStore
{
    public function table(string $col)
    {
        return DB::table(Collections::MAP[$col]['table']);
    }

    private function isKv(string $col): bool
    {
        return ! empty(Collections::MAP[$col]['kv']);
    }

    public static function newId(): string
    {
        return strtolower(Str::random(20));
    }

    /** All records of a collection, each as ['id' => ..., ...fields]. */
    public function all(string $col): array
    {
        return $this->table($col)->get()->map(fn ($r) => $this->toDoc($col, (array) $r))->all();
    }

    public function find(string $col, string $id): ?array
    {
        $r = $this->table($col)->where('id', $id)->first();

        return $r ? $this->toDoc($col, (array) $r) : null;
    }

    public function add(string $col, array $data): string
    {
        $id = self::newId();
        $this->table($col)->insert(['id' => $id] + $this->toRow($col, $data, true));
        $this->bump($col);
        $this->afterWrite($col, $id, true);

        return $id;
    }

    /** Replace the whole record, creating it if missing. */
    public function set(string $col, string $id, array $data): void
    {
        $row = $this->toRow($col, $data, true);
        $q = $this->table($col);
        $existed = $q->clone()->where('id', $id)->exists();
        if ($existed) {
            $q->where('id', $id)->update($row);
        } else {
            $q->insert(['id' => $id] + $row);
        }
        $this->bump($col);
        $this->afterWrite($col, $id, ! $existed);
    }

    /** Merge fields into an existing record. Returns false if it does not exist. */
    public function update(string $col, string $id, array $data): bool
    {
        $q = $this->table($col)->where('id', $id);
        if (! $q->clone()->exists()) {
            return false;
        }
        if ($this->isKv($col)) {
            $cur = $this->find($col, $id) ?? [];
            unset($cur['id']);
            $data = array_merge($cur, $data);
        }
        $row = $this->toRow($col, $data, false);
        if ($row) {
            $q->update($row);
        }
        $this->bump($col);
        $this->afterWrite($col, $id, false);

        return true;
    }

    public function delete(string $col, string $id): void
    {
        $this->table($col)->where('id', $id)->delete();
        $this->bump($col);
        if ($col === 'slaughters') {
            app(SlaughterFees::class)->removed($id);
        }
    }

    /** Keeps records that follow a slaughter (its fees) in step, whichever page or app wrote it. */
    private function afterWrite(string $col, string $id, bool $created): void
    {
        if ($col === 'slaughters') {
            $created ? app(SlaughterFees::class)->created($id) : app(SlaughterFees::class)->changed($id);
        }
    }

    /** Short lease on a record: true when granted to $holder (set-if-not-busy). */
    public function acquire(string $col, string $id, string $holder, int $ttlMs): bool
    {
        $ttlMs = max(1000, min($ttlMs, 60000));

        return DB::transaction(function () use ($col, $id, $holder, $ttlMs) {
            $now = (int) floor(microtime(true) * 1000);
            $row = $this->table($col)->where('id', $id)->lockForUpdate()->first();
            if ($row && $row->lease_expires > $now && $row->lease_holder !== $holder) {
                return false;
            }
            $lease = ['lease_holder' => $holder, 'lease_expires' => $now + $ttlMs];
            if ($row) {
                $this->table($col)->where('id', $id)->update($lease);
            } else {
                $this->table($col)->insert(['id' => $id, 'claimed' => false, 'at' => 0] + $lease);
            }

            return true;
        });
    }

    public function bump(string $col): void
    {
        // upsert() rather than MySQL-only SQL, so the tests can run on SQLite.
        DB::table('collection_versions')->upsert(
            [['name' => $col, 'version' => 1]],
            ['name'],
            ['version' => DB::raw('collection_versions.version + 1')],
        );
    }

    public function versions(): array
    {
        return DB::table('collection_versions')->pluck('version', 'name')->map(fn ($v) => (int) $v)->all();
    }

    /** Screen record → table row. $full: fill fields that are not given with their empty value. */
    public function toRow(string $col, array $data, bool $full): array
    {
        unset($data['id']);
        if ($this->isKv($col)) {
            return ['value' => json_encode($data, JSON_UNESCAPED_UNICODE)];
        }
        $fields = Collections::MAP[$col]['fields'];
        $unknown = array_diff(array_keys($data), array_keys($fields));
        if ($unknown) {
            throw ValidationException::withMessages(['data' => 'Unknown field(s) for '.$col.': '.implode(', ', $unknown)]);
        }
        $row = [];
        foreach ($fields as $key => $spec) {
            [$column, $type] = $spec;
            $default = $spec[2] ?? null;
            if (! array_key_exists($key, $data)) {
                if ($full) {
                    $row[$column] = $default ?? $this->emptyFor($type);
                }

                continue;
            }
            $row[$column] = $this->castIn($col, $key, $type, $data[$key]) ?? $default;
        }

        return $row;
    }

    /** Table row → screen record. */
    public function toDoc(string $col, array $row): array
    {
        if ($this->isKv($col)) {
            return ['id' => $row['id']] + (json_decode($row['value'] ?? 'null', true) ?: []);
        }
        $doc = ['id' => $row['id']];
        foreach (Collections::MAP[$col]['fields'] as $key => [$column, $type]) {
            $doc[$key] = $this->castOut($type, $row[$column] ?? null);
        }
        if ($col === 'pricelists' && ! $doc['prices']) {
            $doc['prices'] = (object) [];
        }

        return $doc;
    }

    private function emptyFor(string $type)
    {
        return match ($type) {
            'num', 'int', 'ts' => 0,
            'bool' => false,
            default => null,
        };
    }

    private function castIn(string $col, string $key, string $type, $v)
    {
        $bad = fn () => throw ValidationException::withMessages(['data' => "Field {$key} of {$col} has an invalid value."]);
        switch ($type) {
            case 'str':
            case 'strn':
                if ($v === null || $v === '') {
                    return null;
                }
                if (! is_scalar($v)) {
                    $bad();
                }
                $choices = Collections::CHOICES[$col.'.'.$key] ?? null;
                if ($choices !== null && ! in_array((string) $v, $choices, true)) {
                    $bad();
                }

                return (string) $v;
            case 'num':
            case 'numn':
                if ($v === null || $v === '') {
                    return $type === 'num' ? 0 : null;
                }
                if (! is_numeric($v) || ! is_finite((float) $v)) {
                    $bad();
                }

                return (float) $v;
            case 'int':
            case 'ts':
                if ($v === null || $v === '') {
                    return 0;
                }
                if (! is_numeric($v)) {
                    $bad();
                }

                return (int) round((float) $v);
            case 'bool':
                return (bool) $v;
            case 'json':
                return $v === null ? null : json_encode($v, JSON_UNESCAPED_UNICODE);
            case 'date':
                if ($v === null || $v === '') {
                    return null;
                }
                if (! is_string($v) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
                    $bad();
                }

                return $v;
        }

        return $v;
    }

    private function castOut(string $type, $v)
    {
        return match ($type) {
            'str' => $v === null ? '' : (string) $v,
            'strn' => $v === null ? null : (string) $v,
            'num' => $v === null ? 0 : $this->number($v),
            'numn' => $v === null ? null : $this->number($v),
            'int', 'ts' => (int) $v,
            'bool' => (bool) $v,
            'json' => $v === null ? null : json_decode($v, true),
            'date' => $v === null ? '' : substr((string) $v, 0, 10),
            default => $v,
        };
    }

    private function number($v)
    {
        $f = (float) $v;

        return floor($f) == $f && abs($f) < 1e15 ? (int) $f : $f;
    }
}
