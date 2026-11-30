<?php

namespace App\Console\Commands;

use App\Support\Collections;
use App\Support\DocumentStore;
use App\Support\Ledger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Loads records exported from the Claude version of the Butchery log
 * (one JSON file per record: <dir>/<collection>/<id>.json) into MariaDB,
 * keeping each record's id so links between records stay intact.
 * People's roles are not imported: their Claude accounts do not exist here.
 */
class ImportArtifactData extends Command
{
    protected $signature = 'butchery:import {dir=storage/app/import} {--fresh : Empty the butchery tables first}';

    protected $description = 'Import records exported from the Claude version of the Butchery log';

    public function handle(DocumentStore $store): int
    {
        $dir = rtrim(str_replace('\\', '/', $this->argument('dir')), '/');
        if (! str_starts_with($dir, '/') && ! preg_match('/^[A-Za-z]:/', $dir)) {
            $dir = base_path($dir);
        }
        if (! is_dir($dir)) {
            $this->error("Folder not found: {$dir}");

            return self::FAILURE;
        }
        $cols = array_values(array_filter(array_keys(Collections::MAP), fn ($c) => is_dir("{$dir}/{$c}")));
        $skipped = array_diff(array_map('basename', glob("{$dir}/*", GLOB_ONLYDIR)), $cols);

        if ($this->option('fresh') && ! $this->confirm('This removes every butchery record in the database before importing. Continue?')) {
            return self::FAILURE;
        }

        DB::transaction(function () use ($store, $dir, $cols) {
            if ($this->option('fresh')) {
                foreach (Collections::MAP as $c => $def) {
                    // Animal types are set up by the app, not imported, so they stay.
                    if ($c !== 'animals') {
                        DB::table($def['table'])->delete();
                    }
                }
            }
            foreach ($cols as $col) {
                $n = 0;
                foreach (glob("{$dir}/{$col}/*.json") as $file) {
                    $doc = json_decode(file_get_contents($file), true);
                    if (! is_array($doc)) {
                        throw new \RuntimeException("Not valid JSON: {$file}");
                    }
                    if ($col === 'pricelists' && ! isset($doc['prices'])) {
                        $doc = $this->goatPrices($doc);
                    }
                    $store->set($col, basename($file, '.json'), $doc);
                    $n++;
                }
                $this->line(str_pad($col, 14).$n.' record(s)');
            }
        });

        if ($skipped) {
            $this->warn('Not imported: '.implode(', ', $skipped).' (accounts and roles of people are set up again in this app).');
        }
        $this->info('Import finished.');

        return self::SUCCESS;
    }

    /**
     * Exported price lists hold one price per item; they were goat prices.
     *
     * @param  array<string, mixed>  $doc
     * @return array<string, mixed>
     */
    private function goatPrices(array $doc): array
    {
        $goat = [];
        foreach (Ledger::ITEMS as $item) {
            if (array_key_exists($item, $doc)) {
                if ($doc[$item] !== null && $doc[$item] !== '') {
                    $goat[$item] = (float) $doc[$item];
                }
                unset($doc[$item]);
            }
        }
        $doc['prices'] = $goat ? [Collections::DEFAULT_ANIMAL => $goat] : (object) [];

        return $doc;
    }
}
