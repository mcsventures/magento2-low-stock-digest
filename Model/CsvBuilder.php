<?php
declare(strict_types=1);

namespace Mconnect\LowStockDigest\Model;

class CsvBuilder
{
    public const HEADER = [
        'sku',
        'name',
        'source_code',
        'source_name',
        'qty',
        'notify_below',
        'stock_status',
        'product_status',
        'product_id',
    ];

    /**
     * @param array<int, array<string, mixed>> $rows
     */
    public function build(array $rows): string
    {
        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            return '';
        }
        fputcsv($handle, self::HEADER, ',', '"', '\\');
        foreach ($rows as $row) {
            fputcsv($handle, [
                $this->safeText((string)$row['sku']),
                $this->safeText((string)$row['name']),
                $this->safeText((string)$row['source_code']),
                $this->safeText((string)$row['source_name']),
                $this->formatQty((float)$row['qty']),
                $this->formatQty((float)$row['notify_qty']),
                $row['is_in_stock'] ? 'In Stock' : 'Out of Stock',
                $row['is_enabled'] ? 'Enabled' : 'Disabled',
                (string)$row['product_id'],
            ], ',', '"', '\\');
        }
        rewind($handle);
        $csv = (string)stream_get_contents($handle);
        fclose($handle);
        return $csv;
    }

    public function formatQty(float $qty): string
    {
        $text = number_format($qty, 4, '.', '');
        $text = rtrim(rtrim($text, '0'), '.');
        return $text === '-0' || $text === '' ? '0' : $text;
    }

    /**
     * Stops spreadsheet programs from running a cell as a formula.
     */
    private function safeText(string $value): string
    {
        if ($value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $value;
        }
        return $value;
    }
}
