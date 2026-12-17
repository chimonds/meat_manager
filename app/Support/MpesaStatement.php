<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use RuntimeException;
use SimpleXMLElement;
use Throwable;
use ZipArchive;

/**
 * Reads the transactions on the "Merchant Account" sheet of an M-Pesa statement (.xlsx,
 * usually saved with a password to open it). The header row is found by its "Receipt No."
 * cell, so title rows above the table are skipped, and columns are matched by name.
 */
class MpesaStatement
{
    public const SHEET = 'Merchant Account';

    /** The password M-Pesa statements are usually saved with, used until one is saved on the Settings page. */
    public const DEFAULT_PASSWORD = '690571';

    private const MAIN_NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    private const REL_NS = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    /**
     * Columns kept, by field, with the heading(s) they may have in the statement
     * (compared in lower case with everything but letters and digits removed).
     */
    private const COLUMNS = [
        'receiptNo' => ['receiptno', 'receiptnumber'],
        'completionTime' => ['completiontime'],
        'details' => ['details'],
        'transactionStatus' => ['transactionstatus'],
        'paidIn' => ['paidin'],
        'withdrawn' => ['withdrawn'],
        'transactionType' => ['transactiontype', 'reasontype'],
    ];

    /** Columns that may be missing from a statement. */
    private const OPTIONAL = ['transactionType'];

    private const HEADINGS = [
        'receiptNo' => 'Receipt No.',
        'completionTime' => 'Completion Time',
        'details' => 'Details',
        'transactionStatus' => 'Transaction Status',
        'paidIn' => 'Paid In',
        'withdrawn' => 'Withdrawn',
        'transactionType' => 'Transaction Type',
    ];

    /**
     * @return list<array{receiptNo: string, completionTime: ?string, details: string, transactionStatus: string, paidIn: float, withdrawn: float, transactionType: string}>
     *
     * @throws RuntimeException with a message for the person uploading.
     */
    public function read(string $bytes, string $password): array
    {
        $rows = $this->sheetRows(EncryptedWorkbook::decrypt($bytes, $password));

        $columns = null;
        $transactions = [];
        foreach ($rows as $cells) {
            if ($columns === null) {
                $columns = $this->headerColumns($cells);

                continue;
            }
            $receipt = trim((string) ($cells[$columns['receiptNo']] ?? ''));
            if ($receipt === '') {
                continue;
            }
            $value = fn (string $field): string => isset($columns[$field]) ? trim((string) ($cells[$columns[$field]] ?? '')) : '';
            $paidIn = $this->amount($value('paidIn'));
            $withdrawn = $this->amount($value('withdrawn'));
            // A payment and the charge on it share a receipt number: a row is the receipt with its amounts.
            $transactions[$receipt.'|'.$paidIn.'|'.$withdrawn] = [
                'receiptNo' => $receipt,
                'completionTime' => $this->dateTime($cells[$columns['completionTime']] ?? null),
                'details' => $value('details'),
                'transactionStatus' => $value('transactionStatus'),
                'paidIn' => $paidIn,
                'withdrawn' => $withdrawn,
                'transactionType' => $value('transactionType'),
            ];
        }

        if ($columns === null) {
            throw new RuntimeException(__('No "Receipt No." heading was found on the :sheet sheet.', ['sheet' => self::SHEET]));
        }

        return array_values($transactions);
    }

    /**
     * Who made a payment, from its Details. M-Pesa writes the payer as
     * "Merchant Payment from - 254741***030 Jane Wanjiku", "Pay Bill from 2547******12 - Jane Wanjiku Acc. 42"
     * or, for a business, "Business Buy Goods by 901670 - Bonga Everywhere Services via API ...".
     * The phone is partly hidden by M-Pesa; a leading 0 is written as 254 so both forms match.
     * The key groups the same person's payments: their phone with their first and last names, ignoring
     * capitals, spaces and middle names. The full statement writes "from 0708***721 - Jane Wanjiku", and
     * "Merchant Payment with OD from 7816730 - Jane Wanjiku" for an overdraft payment, giving its account number.
     *
     * @return array{key: string, name: string, phone: string}
     */
    public static function payer(string $details): array
    {
        $details = trim(preg_replace('/\s+/', ' ', $details));
        $phone = '';
        $name = $details;
        // A payment made through a bank's app names the bank, then the customer: "by 4165147 - KCB PAYMENTS via API REF 254714***566 - Jane Wanjiku".
        if (preg_match('/\bREF\s+([0-9*+]{6,})\s*-\s*(.+)$/i', $details, $m)
            || preg_match('/\bfrom\s*(?:-\s*)?([0-9*+]{6,})\s*-?\s*(.+?)(?:\s+Acc\.?(?:\s.*)?)?$/i', $details, $m)) {
            $phone = preg_replace('/^\+?0(?=\d)/', '254', ltrim($m[1], '+'));
            $name = $m[2];
        } elseif (preg_match('/\bby\s+\d+\s*-\s*(.+?)(?:\s+via\b.*)?$/i', $details, $m)) {
            $name = $m[1];
        }
        $name = mb_convert_case(trim($name), MB_CASE_TITLE, 'UTF-8');

        // Statements differ in whether they give middle names ("Jane Wanjiku" and "Jane Akinyi Wanjiku"),
        // so a person is matched by phone with their first and last names.
        $words = preg_split('/\s+/', mb_strtolower($name, 'UTF-8'), -1, PREG_SPLIT_NO_EMPTY);
        $short = $words ? $words[0].(count($words) > 1 ? ' '.end($words) : '') : '';

        return ['key' => $phone.'|'.$short, 'name' => $name, 'phone' => $phone];
    }

    /**
     * Where each field's column is, from the first row that has a "Receipt No." heading;
     * null while the rows are still above the table.
     *
     * @param  array<int, string|float|null>  $cells
     * @return array<string, int>|null
     */
    private function headerColumns(array $cells): ?array
    {
        $headings = array_map(fn ($cell) => preg_replace('/[^a-z0-9]/', '', strtolower((string) $cell)), $cells);
        $found = [];
        foreach (self::COLUMNS as $field => $names) {
            foreach ($names as $name) {
                $index = array_search($name, $headings, true);
                if ($index !== false) {
                    $found[$field] = $index;

                    break;
                }
            }
        }
        if (! isset($found['receiptNo'])) {
            return null;
        }
        $missing = array_diff(array_keys(self::COLUMNS), array_keys($found), self::OPTIONAL);
        if ($missing) {
            throw new RuntimeException(__('The :sheet sheet has no column for: :list', [
                'sheet' => self::SHEET,
                'list' => implode(', ', array_map(fn ($field) => self::HEADINGS[$field], $missing)),
            ]));
        }

        return $found;
    }

    /** "1,500.00", "-30.00" or a number → a positive amount. */
    private function amount(string $value): float
    {
        return round(abs((float) preg_replace('/[^0-9.\-]/', '', $value)), 2);
    }

    /** An Excel date number or a date and time written out → "Y-m-d H:i:s". */
    private function dateTime(string|float|null $value): ?string
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }
        if (is_numeric($value)) {
            $seconds = (int) round(((float) $value - 25569) * 86400);

            return gmdate('Y-m-d H:i:s', $seconds);
        }
        $value = trim((string) $value);
        foreach (['Y-m-d H:i:s', 'd-m-Y H:i:s', 'd/m/Y H:i:s', 'd.m.Y H:i:s', 'Y-m-d H:i', 'd-m-Y H:i', 'd/m/Y H:i'] as $format) {
            $date = CarbonImmutable::createFromFormat('!'.$format, $value);
            if ($date !== null && $date->format($format) === $value) {
                return $date->format('Y-m-d H:i:s');
            }
        }
        try {
            return CarbonImmutable::parse($value)->format('Y-m-d H:i:s');
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * The rows of the Merchant Account sheet, each as column index => value.
     *
     * @return list<array<int, string|float|null>>
     */
    private function sheetRows(string $xlsx): array
    {
        $path = tempnam(sys_get_temp_dir(), 'mpesa');
        file_put_contents($path, $xlsx);
        $zip = new ZipArchive;
        try {
            if ($zip->open($path) !== true) {
                throw new RuntimeException(__('This is not an Excel workbook.'));
            }
            $sheetPath = $this->sheetPath($zip);
            $strings = $this->sharedStrings($zip);
            $xml = $this->xml($zip, $sheetPath);
        } finally {
            $zip->close();
            @unlink($path);
        }

        $rows = [];
        foreach ($xml->children(self::MAIN_NS)->sheetData->children(self::MAIN_NS)->row as $row) {
            $cells = [];
            $next = 0;
            foreach ($row->children(self::MAIN_NS)->c as $cell) {
                $reference = (string) $cell->attributes()['r'];
                $index = $reference !== '' ? $this->columnIndex($reference) : $next;
                $next = $index + 1;
                $cells[$index] = $this->cellValue($cell, $strings);
            }
            $rows[] = $cells;
        }

        return $rows;
    }

    private function sheetPath(ZipArchive $zip): string
    {
        $workbook = $this->xml($zip, 'xl/workbook.xml');
        $sheets = [];
        foreach ($workbook->children(self::MAIN_NS)->sheets->children(self::MAIN_NS)->sheet as $sheet) {
            $sheets[trim((string) $sheet->attributes()['name'])] = (string) $sheet->attributes(self::REL_NS)['id'];
        }
        $names = array_keys($sheets);
        // The daily statement names the sheet "Merchant Account"; the full statement (Statement_All_Transactions)
        // names it "M-PESA FULL STATEMENT - Merchant…", cut short by Excel's 31-character limit.
        $chosen = collect($names)->first(fn ($name) => strcasecmp($name, self::SHEET) === 0)
            ?? collect($names)->first(fn ($name) => stripos($name, 'merchan') !== false);
        $relationId = $chosen === null ? null : $sheets[$chosen];
        if ($relationId === null) {
            throw new RuntimeException(__('The workbook has no sheet named :sheet. Its sheets are: :list', ['sheet' => self::SHEET, 'list' => implode(', ', $names)]));
        }

        foreach ($this->xml($zip, 'xl/_rels/workbook.xml.rels')->children() as $relation) {
            if ((string) $relation->attributes()['Id'] === $relationId) {
                $target = ltrim((string) $relation->attributes()['Target'], '/');

                return str_starts_with($target, 'xl/') ? $target : 'xl/'.$target;
            }
        }

        throw new RuntimeException(__('The :sheet sheet cannot be read.', ['sheet' => self::SHEET]));
    }

    /** @return list<string> */
    private function sharedStrings(ZipArchive $zip): array
    {
        if ($zip->locateName('xl/sharedStrings.xml') === false) {
            return [];
        }
        $strings = [];
        foreach ($this->xml($zip, 'xl/sharedStrings.xml')->children(self::MAIN_NS)->si as $item) {
            $strings[] = $this->text($item);
        }

        return $strings;
    }

    /** @param  list<string>  $strings */
    private function cellValue(SimpleXMLElement $cell, array $strings): string|float|null
    {
        $type = (string) $cell->attributes()['t'];
        $children = $cell->children(self::MAIN_NS);
        if ($type === 'inlineStr') {
            return $this->text($children->is);
        }
        if (! isset($children->v)) {
            return null;
        }
        $value = (string) $children->v;

        return match ($type) {
            's' => $strings[(int) $value] ?? '',
            'str', 'e' => $value,
            'b' => $value === '1' ? 'TRUE' : 'FALSE',
            default => is_numeric($value) ? (float) $value : $value,
        };
    }

    /** The text of a shared or inline string, joining rich-text runs. */
    private function text(SimpleXMLElement $item): string
    {
        $children = $item->children(self::MAIN_NS);
        if (isset($children->t)) {
            return (string) $children->t;
        }
        $text = '';
        foreach ($children->r as $run) {
            $text .= (string) $run->children(self::MAIN_NS)->t;
        }

        return $text;
    }

    /** "C12" → 2 */
    private function columnIndex(string $reference): int
    {
        $letters = preg_replace('/[^A-Z]/', '', strtoupper($reference));
        $index = 0;
        foreach (str_split($letters) as $letter) {
            $index = $index * 26 + (ord($letter) - 64);
        }

        return $index - 1;
    }

    private function xml(ZipArchive $zip, string $name): SimpleXMLElement
    {
        $content = $zip->getFromName($name);
        $xml = $content === false ? false : @simplexml_load_string($content);
        if ($xml === false) {
            throw new RuntimeException(__('The workbook cannot be read. Check that it is an M-Pesa statement.'));
        }

        return $xml;
    }
}
