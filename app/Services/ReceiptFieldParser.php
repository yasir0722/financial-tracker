<?php

namespace App\Services;

use Carbon\CarbonImmutable;

/**
 * Suggests merchant, date, total and currency from OCR text. Values that cannot be
 * read are left null and explained in "issues"; nothing is guessed from bare numbers.
 */
class ReceiptFieldParser
{
    private const MONTHS = [
        'jan' => 1, 'feb' => 2, 'mar' => 3, 'mac' => 3, 'apr' => 4, 'may' => 5, 'mei' => 5,
        'jun' => 6, 'jul' => 7, 'aug' => 8, 'ogo' => 8, 'sep' => 9, 'oct' => 10, 'okt' => 10,
        'nov' => 11, 'dec' => 12, 'dis' => 12,
    ];

    private const AMOUNT = '/(?<![\d.,-])(?:\d{1,3}(?:,\d{3})+|\d{1,13})\.\d{2}(?![\d%]|\.\d)/';

    /**
     * @return array{fields: array{merchant: ?string, receipt_date: ?string, total_amount: ?string, currency: ?string}, issues: array<string, string>}
     */
    public function parse(string $text): array
    {
        $lines = [];
        foreach (preg_split('/\R/', mb_scrub($text)) as $line) {
            $line = trim(preg_replace('/\s+/u', ' ', $line));
            if ($line !== '') {
                $lines[] = $line;
            }
        }

        $issues = [];

        return [
            'fields' => [
                'merchant' => $this->merchant($lines, $issues),
                'receipt_date' => $this->date($lines, $issues),
                'total_amount' => $this->total($lines, $issues),
                'currency' => $this->currency($lines, $issues),
            ],
            'issues' => $issues,
        ];
    }

    private function merchant(array $lines, array &$issues): ?string
    {
        $skip = '/^(?:(?:sample |tax |cash |official |sales |simplified )*(?:receipt|invoice|bill)\b|resit|invois|welcome|selamat|thank|terima|'
            . 'tel\b|phone|fax|hp\b|email|date|tarikh|time|masa|no\b|lot\b|jalan\b|jln\b|\d+\s*,?\s*(?:jalan|jln)\b|'
            . 'reg\b|co\.? ?reg|company (?:no|reg)|(?:sst|gst|tax)\b|cashier|table|order|total|subtotal)|www\.|https?:|@/i';
        $candidates = [];

        foreach (array_slice($lines, 0, 8) as $line) {
            // Drop a trailing company registration number such as "(123456-X)".
            $name = trim(preg_replace('/\s*\(?\b\d{6,12}(?:-[A-Z])?\b\)?.*$/i', '', $line), " \t*-=_|:.");
            $letters = preg_match_all('/\p{L}/u', $name);
            if ($letters < 3 || $letters < mb_strlen($name) / 2 || preg_match($skip, $name)) {
                continue;
            }
            if (preg_match('/\b(?:sdn\.? ?bhd|berhad|bhd|enterprise|trading|plt)\b/i', $name)) {
                return mb_substr($name, 0, 255);
            }
            $candidates[] = $name;
        }

        if ($candidates === []) {
            $issues['merchant'] = 'No merchant name was found.';
            return null;
        }

        return mb_substr($candidates[0], 0, 255);
    }

    private function date(array $lines, array &$issues): ?string
    {
        $ranked = [];
        foreach ($lines as $line) {
            if (preg_match('/\b(?:due|expir\w*|exp|valid|until|before|next|warranty|delivery|luput)\b/i', $line)) {
                continue;
            }
            $dates = $this->datesIn($line);
            if ($dates === []) {
                continue;
            }
            $rank = match (true) {
                (bool) preg_match('/\border(?:ed)?\b/i', $line) => 2,
                (bool) preg_match('/\b(?:date|tarikh)\b/i', $line) => 0,
                default => 1,
            };
            $ranked[$rank] = array_merge($ranked[$rank] ?? [], $dates);
        }

        if ($ranked === []) {
            $issues['receipt_date'] = 'No valid receipt date was found.';
            return null;
        }

        ksort($ranked);
        $dates = array_values(array_unique(reset($ranked)));
        if (count($dates) > 1) {
            $issues['receipt_date'] = 'More than one possible date was found. Check the date.';
        } elseif (array_key_first($ranked) === 2) {
            $issues['receipt_date'] = 'Only an order date was found. The payment date may differ.';
        }

        return $dates[0];
    }

    /** @return list<string> */
    private function datesIn(string $line): array
    {
        $found = [];

        preg_match_all('/(?<![\d\/.-])(\d{4})([\/.-])(\d{1,2})\2(\d{1,2})(?!\d)/', $line, $matches, PREG_SET_ORDER);
        foreach ($matches as $m) {
            $found[] = [$m[1], $m[3], $m[4]];
        }

        // Malaysian receipts write the day first.
        preg_match_all('/(?<![\d\/.-])(\d{1,2})([\/.-])(\d{1,2})\2(\d{4}|\d{2})(?![\d\/]|[.-]\d)/', $line, $matches, PREG_SET_ORDER);
        foreach ($matches as $m) {
            $found[] = [$m[4], $m[3], $m[1]];
        }

        preg_match_all('/(?<!\d)(\d{1,2})[ .\/-]*([a-z]{3,9})[ .,\/-]*(\d{4}|\d{2})(?![\d:])/i', $line, $matches, PREG_SET_ORDER);
        foreach ($matches as $m) {
            $found[] = [$m[3], $this->month($m[2]), $m[1]];
        }

        preg_match_all('/\b([a-z]{3,9})\.? (\d{1,2}),? (\d{4})(?!\d)/i', $line, $matches, PREG_SET_ORDER);
        foreach ($matches as $m) {
            $found[] = [$m[3], $this->month($m[1]), $m[2]];
        }

        $latest = CarbonImmutable::now('Asia/Kuala_Lumpur')->toDateString();
        $dates = [];
        foreach ($found as [$year, $month, $day]) {
            $year = strlen($year) === 2 ? 2000 + (int) $year : (int) $year;
            if ($year < 2000 || !checkdate((int) $month, (int) $day, $year)) {
                continue;
            }
            $date = sprintf('%04d-%02d-%02d', $year, $month, $day);
            if ($date <= $latest) {
                $dates[] = $date;
            }
        }

        return $dates;
    }

    private function month(string $name): int
    {
        $pattern = '/^(?:jan(?:uary|uari)?|feb(?:ruary|ruari)?|mar(?:ch)?|mac|apr(?:il)?|may|mei|june?|jul(?:y|ai)?|aug(?:ust)?|'
            . 'ogos?|sept?(?:ember)?|o[ck]t(?:ober)?|nov(?:ember)?|dec(?:ember)?|dis(?:ember)?)$/i';

        return preg_match($pattern, $name) ? self::MONTHS[strtolower(substr($name, 0, 3))] : 0;
    }

    private function total(array $lines, array &$issues): ?string
    {
        $ignore = '/\bsub[ -]?(?:total|jumlah)\b|\b(?:total|jumlah) (?:qty|quantity|items?|savings?|saved|discounts?|diskaun|tax|sst|gst|points?|rounding|cukai)\b|'
            . '\b(?:tax|sst|gst|discount|excl\w*|before)\b.*\btotal\b|\btotal\b.*\b(?:excl\w*|before)\b|\b(?:tendered|change|baki|balance b\/f)\b/i';
        $tiers = [
            '/\b(?:grand total|nett? total|total nett?|total due|amount due|balance due|total payable|amount payable|total paid|total amount|jumlah besar|jumlah bayaran)\b/i',
            '/\b(?:total|jumlah)\b/i',
            '/\b(?:amount|amaun)\b/i',
        ];

        foreach ($tiers as $tier) {
            $amounts = [];
            foreach ($lines as $index => $line) {
                if (!preg_match($tier, $line) || preg_match($ignore, $line)) {
                    continue;
                }
                // Some layouts put the amount alone on the line below its label.
                $next = $lines[$index + 1] ?? '';
                if (!preg_match('/\d/', $line) && preg_match('/^(?:RM|[A-Z]{3})? ?[\d.,]+$/i', $next)) {
                    $line = $next;
                }
                if (preg_match_all(self::AMOUNT, $line, $matches)) {
                    $amounts[] = str_replace(',', '', end($matches[0]));
                }
            }

            if ($amounts !== []) {
                if (count(array_unique($amounts)) > 1) {
                    $issues['total_amount'] = 'More than one possible total was found. Check the amount.';
                }
                return end($amounts);
            }
        }

        $issues['total_amount'] = 'No labelled total was found.';
        return null;
    }

    private function currency(array $lines, array &$issues): ?string
    {
        $text = implode("\n", $lines);
        $found = [];
        if (preg_match('/\bRM(?=\b|\d)|\bMYR(?=\b|\d)/', $text)) {
            $found[] = 'MYR';
        }
        if (preg_match_all('/\b(USD|SGD|EUR|GBP|IDR|THB|JPY|CNY|AUD)(?=\b|\d)/', $text, $matches)) {
            $found = array_merge($found, $matches[1]);
        }
        foreach (['US$' => 'USD', 'S$' => 'SGD', '€' => 'EUR', '£' => 'GBP'] as $symbol => $code) {
            if (preg_match('/(?<![A-Z])' . preg_quote($symbol, '/') . '/u', $text)) {
                $found[] = $code;
            }
        }
        $found = array_values(array_unique($found));

        if (count($found) === 1) {
            return $found[0];
        }

        $issues['currency'] = $found === [] ? 'No currency was found.' : 'More than one currency was found.';
        return null;
    }
}
