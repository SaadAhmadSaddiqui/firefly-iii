<?php

declare(strict_types=1);

namespace FireflyIII\Services\BankImport;

use Carbon\Carbon;
use FireflyIII\Models\Account;
use FireflyIII\Models\AccountType;

/**
 * Parses the text of an ADCB credit card statement PDF ("Credit Card Statement" from the ADCB app).
 *
 * The import page extracts the PDF's text in the browser (pdf.js) and posts it here, one visual row
 * per line. `pdftotext -layout` output works too. PDF text extraction sometimes splits a row's amount
 * onto a later line, so rows and amounts are collected separately and paired in order.
 */
class AdcbParser
{
    private array $expenseAccountCache = [];
    private array $revenueAccountCache = [];
    private array $skipped = [];

    private const ROW_PATTERN    = '/^\s*(\d{2}\/\d{2}\/\d{4})\s+(.+?)\s+(DR|CR)\b(.*)$/';
    // Statements print large amounts both with and without thousands separators (1,481.35 / 1481.35).
    private const AMOUNT_PATTERN = '/(?<![\d\/.])(?:\d{1,3}(?:,\d{3})+|\d+)(?:\.\d{1,2})?(?![\d\/])/';

    public function __construct()
    {
        $this->loadAccountCaches();
    }

    /**
     * @return array{transactions: array[], skipped: array[]}
     */
    public function parse(string $rawContent, int $sourceAccountId): array
    {
        $this->skipped = [];

        $lines = preg_split('/\r?\n/', $rawContent) ?: [];

        // Only read below the table header, so the summary figures (balance, limit) aren't taken as amounts.
        $start = 0;
        foreach ($lines as $i => $line) {
            if (str_contains($line, 'Transaction Date') && str_contains($line, 'Amount')) {
                $start = $i + 1;
                break;
            }
        }

        $rows    = [];
        $amounts = [];
        foreach (array_slice($lines, $start) as $line) {
            if ('' === trim($line)) {
                continue;
            }
            $rest = $line;
            if (1 === preg_match(self::ROW_PATTERN, $line, $m)) {
                $rows[] = ['date' => $m[1], 'description' => trim($m[2]), 'direction' => $m[3]];
                $rest   = $m[4];
            }
            if (preg_match_all(self::AMOUNT_PATTERN, $rest, $am) > 0) {
                foreach ($am[0] as $a) {
                    $amounts[] = (float) str_replace(',', '', $a);
                }
            }
        }

        if (0 === count($rows)) {
            return ['transactions' => [], 'skipped' => [['reason' => 'No statement rows found. Expected lines like "03/12/2026  MERCHANT  DR  75.00".', 'description' => '']]];
        }
        if (count($rows) !== count($amounts)) {
            return ['transactions' => [], 'skipped' => [[
                'reason'      => sprintf('Found %d rows but %d amounts; the PDF text did not line up. Paste the rows as "date description DR amount", one per line.', count($rows), count($amounts)),
                'description' => '',
            ]]];
        }

        // Statement is newest-first; import oldest-first.
        $rows    = array_reverse($rows);
        $amounts = array_reverse($amounts);

        $seen   = [];
        $mapped = [];
        foreach ($rows as $i => $row) {
            $key        = sprintf('%s|%s|%s|%.2f', $row['date'], $row['description'], $row['direction'], $amounts[$i]);
            $seen[$key] = ($seen[$key] ?? 0) + 1;
            $result     = $this->mapRow($row, $amounts[$i], $sourceAccountId, $key, $seen[$key]);
            if (null !== $result) {
                $mapped[] = $result;
            }
        }

        return ['transactions' => $mapped, 'skipped' => $this->skipped];
    }

    private function mapRow(array $row, float $amount, int $sourceAccountId, string $key, int $occurrence): ?array
    {
        if ($amount <= 0) {
            return null;
        }

        $rawDesc = $row['description'];
        $isDebit = 'DR' === $row['direction'];
        $line    = sprintf('%s  %s  %s  %.2f', $row['date'], $rawDesc, $row['direction'], $amount);

        if (!$isDebit && $this->isCardPayment($rawDesc)) {
            $this->skipped[] = [
                'reason'        => 'CC payment already imported as transfer',
                'description'   => $rawDesc,
                'date'          => $row['date'],
                'amount'        => (string) $amount,
                'currency_code' => 'AED',
                'type'          => 'deposit',
                'original_raw'  => $line,
            ];

            return null;
        }

        $date     = Carbon::createFromFormat('d/m/Y', $row['date'], 'Asia/Dubai')->startOfDay();
        $merchant = $this->cleanMerchantName($rawDesc);
        // ADCB's export has no reference numbers. Identical rows on one day are told apart by their order.
        $externalId = 'adcb-' . md5(sprintf('%s|%d', $key, $occurrence));
        $notes      = sprintf("ADCB statement\nDescription: %s", $rawDesc);
        $tags       = ['adcb-cc'];

        if ($isDebit) {
            return [
                'type'               => 'withdrawal',
                'date'               => $date,
                'amount'             => (string) $amount,
                'currency_code'      => 'AED',
                'description'        => $merchant,
                'source_id'          => $sourceAccountId,
                'source_name'        => null,
                'destination_id'     => null,
                'destination_name'   => $this->matchAccount($merchant, $this->expenseAccountCache),
                'tags'               => $tags,
                'notes'              => $notes,
                'external_id'        => $externalId,
                'dedupe_by_account'  => true,
                'internal_reference' => null,
                'original_raw'       => $line,
            ];
        }

        return [
            'type'               => 'deposit',
            'date'               => $date,
            'amount'             => (string) $amount,
            'currency_code'      => 'AED',
            'description'        => $merchant,
            'source_id'          => null,
            'source_name'        => $this->matchAccount($merchant, $this->revenueAccountCache),
            'destination_id'     => $sourceAccountId,
            'destination_name'   => null,
            'tags'               => $tags,
            'notes'              => $notes,
            'external_id'        => $externalId,
            'dedupe_by_account'  => true,
            'internal_reference' => null,
            'original_raw'       => $line,
        ];
    }

    private function isCardPayment(string $desc): bool
    {
        $upper = strtoupper($desc);

        return str_contains($upper, 'PAYMENT') || str_contains($upper, 'THANK YOU');
    }

    private function cleanMerchantName(string $raw): string
    {
        $name = preg_replace('/^(QLUB|SP|SQ)\s*\*\s*/i', '', trim($raw)) ?? $raw;
        $name = preg_replace('/\s+(DUBAI|SHARJAH|SHJ|DXB|ABU DHABI|AJMAN|AUH)\s*$/i', '', $name) ?? $name;
        $name = preg_replace('/\s+/', ' ', trim($name)) ?? $name;

        $words = [];
        foreach (explode(' ', $name) as $word) {
            $words[] = (mb_strtoupper($word) === $word && mb_strlen($word) > 3) ? mb_convert_case($word, MB_CASE_TITLE) : $word;
        }
        $name = implode(' ', $words);

        return '' === $name ? trim($raw) : $name;
    }

    private function matchAccount(string $name, array $cache): string
    {
        $lower = mb_strtolower(trim($name));
        foreach ($cache as $accountName) {
            if (mb_strtolower($accountName) === $lower) {
                return $accountName;
            }
        }

        return $name;
    }

    private function loadAccountCaches(): void
    {
        $expenseType = AccountType::where('type', 'Expense account')->first();
        if ($expenseType) {
            $this->expenseAccountCache = Account::where('account_type_id', $expenseType->id)->whereNull('deleted_at')->pluck('name')->toArray();
        }
        $revenueType = AccountType::where('type', 'Revenue account')->first();
        if ($revenueType) {
            $this->revenueAccountCache = Account::where('account_type_id', $revenueType->id)->whereNull('deleted_at')->pluck('name')->toArray();
        }
    }
}
