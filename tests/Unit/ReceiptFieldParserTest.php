<?php

namespace Tests\Unit;

use App\Services\ReceiptFieldParser;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ReceiptFieldParserTest extends TestCase
{
    protected function setUp(): void
    {
        CarbonImmutable::setTestNow('2026-12-31 04:00:00');
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
    }

    #[DataProvider('receipts')]
    public function test_it_reads_fields(string $text, ?string $merchant, ?string $date, ?string $total, ?string $currency, array $issues = []): void
    {
        $result = (new ReceiptFieldParser())->parse($text);

        $this->assertSame([
            'merchant' => $merchant,
            'receipt_date' => $date,
            'total_amount' => $total,
            'currency' => $currency,
        ], $result['fields']);
        $this->assertSame($issues, array_keys($result['issues']));
    }

    public static function receipts(): array
    {
        return [
            'grocery' => ["KEDAI RUNCIT CONTOH\n12 Jalan Ujian\nDate: 30/12/2026 14:35\nBeras 1 RM 28.90\nSubtotal RM 49.20\nSST 6% RM 2.95\nTOTAL RM 52.15",
                'KEDAI RUNCIT CONTOH', '2026-12-30', '52.15', 'MYR'],
            'company, rounding and cash' => ["TAX INVOICE\nABC MOTOR SDN BHD (123456-X)\n5-3-26\nTotal 1,234.53\nRounding 0.02\nNett Total RM1,234.55\nCash 1,300.00\nChange 65.45",
                'ABC MOTOR SDN BHD', '2026-03-05', '1234.55', 'MYR'],
            'malay' => ["RESIT\nWarung Pak Ali\nTarikh: 5 Ogos 2026\nJumlah\nRM 12.50\nTerima kasih",
                'Warung Pak Ali', '2026-08-05', '12.50', 'MYR'],
            'service dates' => ["Bengkel Jaya\nNext service date: 01/06/2026\nDate: 01-Dec-2026\nTotal Qty 3.00\nTotal (RM) 300.00",
                'Bengkel Jaya', '2026-12-01', '300.00', 'MYR'],
            'tax inclusive total' => ["Kopi Kita\n2026-12-01\nTotal incl. SST RM 10.60\nTotal SST RM 0.60",
                'Kopi Kita', '2026-12-01', '10.60', 'MYR'],
            'foreign order' => ["Web Shop\nOrder date: Dec 1, 2026\nTotal US$ 20.00",
                'Web Shop', '2026-12-01', '20.00', 'USD', ['receipt_date']],
            'conflicting values' => ["Kedai Dua\nDate 01/12/2026\nDate 02/12/2026\nTotal RM 5.00\nTotal RM 7.00",
                'Kedai Dua', '2026-12-01', '7.00', 'MYR', ['receipt_date', 'total_amount']],
            'invalid and future dates' => ["Kedai Tiga\n31/02/2026\n01/01/2027\nItem 5.00",
                'Kedai Tiga', null, null, null, ['receipt_date', 'total_amount', 'currency']],
            'negative total is not read as a purchase' => ["Kedai Empat\n01/12/2026\nTotal RM -5.00",
                'Kedai Empat', '2026-12-01', null, 'MYR', ['total_amount']],
            'empty' => ['', null, null, null, null, ['merchant', 'receipt_date', 'total_amount', 'currency']],
        ];
    }
}
