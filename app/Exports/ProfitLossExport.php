<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class ProfitLossExport implements FromArray, ShouldAutoSize, WithStyles
{
    /** @param array $data Financials::summary() output plus 'company' and 'period' labels */
    public function __construct(protected array $data) {}

    public function array(): array
    {
        $d = $this->data;
        $pct = fn ($v) => $d['net_revenue'] > 0 ? round($v / $d['net_revenue'] * 100, 1) . '%' : '';

        return [
            [$d['company'] ?? 'Profit & Loss'],
            ['Profit & Loss Statement', $d['period'] ?? ''],
            ['All figures in INR, excluding GST'],
            [],
            ['Line item', 'Amount (₹)', '% of net revenue'],
            ['Product sales', round($d['product_revenue'], 2), ''],
            ['Service income', round($d['service_revenue'], 2), ''],
            ['Less: sales returns (credit notes)', -round($d['returns'], 2), ''],
            ['Net revenue', round($d['net_revenue'], 2), '100%'],
            ['Less: cost of goods sold (FIFO)', -round($d['cogs'], 2), $pct($d['cogs'])],
            ['Gross profit', round($d['gross_profit'], 2), $pct($d['gross_profit'])],
            ['Less: operating expenses', -round($d['expenses'], 2), $pct($d['expenses'])],
            ['Net profit', round($d['net_profit'], 2), $pct($d['net_profit'])],
            [],
            ['GST collected (not income)', round($d['gst_collected'], 2), ''],
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        $sheet->getStyle('B6:B15')->getNumberFormat()->setFormatCode('#,##,##0.00;[Red]-#,##,##0.00');

        return [
            1  => ['font' => ['bold' => true, 'size' => 14]],
            2  => ['font' => ['bold' => true]],
            5  => ['font' => ['bold' => true], 'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => 'F4E3D5']]],
            9  => ['font' => ['bold' => true]],
            11 => ['font' => ['bold' => true]],
            13 => ['font' => ['bold' => true], 'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => 'FBF4EE']]],
        ];
    }
}
