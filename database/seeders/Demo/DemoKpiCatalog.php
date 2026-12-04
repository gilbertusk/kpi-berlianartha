<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

/**
 * Three demo KPIs per team. Names come from the PRD Lampiran A candidate list;
 * unit, direction, target, and weight are DEMO choices made only so the local
 * preview can calculate scores. None of them is an approved definition.
 *
 * kpi: [suffix, name, unit, value type, direction, demo target, weight %]
 */
final class DemoKpiCatalog
{
    /**
     * @var array<string, list<array{0: string, 1: string, 2: string, 3: string, 4: string, 5: string, 6: string}>>
     */
    public const TEAMS = [
        'COMSUP-SALES' => [
            ['REVENUE', 'Revenue achievement', 'percent', 'percentage', 'higher_is_better', '100', '50'],
            ['QUOTE-CONV', 'Quotation conversion rate', 'percent', 'percentage', 'higher_is_better', '35', '30'],
            ['ORDER-CANCEL', 'Jumlah order batal', 'count', 'integer', 'lower_is_better', '3', '20'],
        ],
        'COMSUP-CS' => [
            ['RESPONSE', 'Response time kepada customer', 'hours', 'decimal', 'lower_is_better', '4', '40'],
            ['ENTRY-ACC', 'Order entry accuracy', 'percent', 'percentage', 'higher_is_better', '98', '35'],
            ['CSAT', 'Customer satisfaction', 'percent', 'percentage', 'higher_is_better', '90', '25'],
        ],
        'COMSUP-RND-COSTING' => [
            ['COST-LEAD', 'Costing lead time', 'days', 'decimal', 'lower_is_better', '3', '40'],
            ['COST-ACC', 'Ketepatan estimasi biaya', 'percent', 'percentage', 'higher_is_better', '95', '40'],
            ['SAMPLE', 'Sample completion lead time', 'days', 'decimal', 'lower_is_better', '5', '20'],
        ],
        'COMSUP-DESIGN-A' => [
            ['ART-LEAD', 'Artwork lead time', 'days', 'decimal', 'lower_is_better', '2', '40'],
            ['FIRST-PASS', 'First approval pass rate', 'percent', 'percentage', 'higher_is_better', '85', '40'],
            ['ART-ERROR', 'Kesalahan artwork yang masuk produksi', 'count', 'integer', 'lower_is_better', '1', '20'],
        ],
        'COMSUP-DESIGN-B' => [
            ['ART-LEAD', 'Artwork lead time', 'days', 'decimal', 'lower_is_better', '2', '40'],
            ['FIRST-PASS', 'First approval pass rate', 'percent', 'percentage', 'higher_is_better', '85', '40'],
            ['ART-ERROR', 'Kesalahan artwork yang masuk produksi', 'count', 'integer', 'lower_is_better', '1', '20'],
        ],
        'COMSUP-ADMIN-PPIC' => [
            ['SCHEDULE', 'Production schedule attainment', 'percent', 'percentage', 'higher_is_better', '95', '40'],
            ['WO-RELEASE', 'Work order release tepat waktu', 'percent', 'percentage', 'higher_is_better', '95', '35'],
            ['WO-OVERDUE', 'Work order overdue', 'count', 'integer', 'lower_is_better', '5', '25'],
        ],
        'COMSUP-PURCHASING' => [
            ['SUP-OTD', 'Supplier on time delivery', 'percent', 'percentage', 'higher_is_better', '95', '40'],
            ['PR-PO', 'Purchase request to purchase order lead time', 'days', 'decimal', 'lower_is_better', '2', '35'],
            ['SHORTAGE', 'Material shortage', 'count', 'integer', 'lower_is_better', '2', '25'],
        ],
        'COMSUP-HR' => [
            ['RECRUIT', 'Recruitment lead time', 'days', 'decimal', 'lower_is_better', '30', '35'],
            ['ATTEND', 'Kehadiran karyawan', 'percent', 'percentage', 'higher_is_better', '97', '35'],
            ['TRAINING', 'Training completion', 'percent', 'percentage', 'higher_is_better', '90', '30'],
        ],
        'COMSUP-GA' => [
            ['FACILITY', 'Penyelesaian permintaan fasilitas sesuai SLA', 'percent', 'percentage', 'higher_is_better', '95', '40'],
            ['UPTIME', 'Facility uptime', 'percent', 'percentage', 'higher_is_better', '99', '35'],
            ['SAFETY', 'Safety finding closure', 'percent', 'percentage', 'higher_is_better', '90', '25'],
        ],
        'ACC-ADMIN' => [
            ['JOURNAL', 'Ketepatan input jurnal', 'percent', 'percentage', 'higher_is_better', '99', '40'],
            ['CLOSING', 'Closing bulanan tepat waktu', 'days', 'decimal', 'lower_is_better', '5', '35'],
            ['RECON', 'Reconciliation completion', 'percent', 'percentage', 'higher_is_better', '100', '25'],
        ],
        'ACC-AR' => [
            ['DSO', 'Days Sales Outstanding', 'days', 'decimal', 'lower_is_better', '45', '40'],
            ['COLLECTION', 'Collection rate', 'percent', 'percentage', 'higher_is_better', '90', '40'],
            ['OVERDUE', 'Overdue invoice percentage', 'percent', 'percentage', 'lower_is_better', '10', '20'],
        ],
        'ACC-TAX-INVOICE' => [
            ['ON-TIME', 'Faktur pajak diterbitkan tepat waktu', 'percent', 'percentage', 'higher_is_better', '98', '40'],
            ['ACCURACY', 'Tax invoice accuracy', 'percent', 'percentage', 'higher_is_better', '99', '40'],
            ['REVISED', 'Jumlah faktur pajak yang direvisi', 'count', 'integer', 'lower_is_better', '2', '20'],
        ],
        'PROD-WOVEN' => [
            ['GOOD-OUTPUT', 'Good output', 'pieces', 'integer', 'higher_is_better', '120000', '40'],
            ['YIELD', 'Production yield', 'percent', 'percentage', 'higher_is_better', '95', '35'],
            ['REJECT', 'Reject rate', 'percent', 'percentage', 'lower_is_better', '3', '25'],
        ],
        'PROD-WAREHOUSE' => [
            ['INV-ACC', 'Inventory accuracy', 'percent', 'percentage', 'higher_is_better', '99', '40'],
            ['PICKING', 'Picking accuracy', 'percent', 'percentage', 'higher_is_better', '99', '35'],
            ['STOCKOUT', 'Stockout frequency', 'count', 'integer', 'lower_is_better', '2', '25'],
        ],
        'PROD-SCREEN-PRINT' => [
            ['OUTPUT-HOUR', 'Good output per jam', 'pieces', 'decimal', 'higher_is_better', '800', '40'],
            ['FPY', 'First pass yield', 'percent', 'percentage', 'higher_is_better', '95', '35'],
            ['REJECT', 'Reject printing', 'percent', 'percentage', 'lower_is_better', '3', '25'],
        ],
        'PROD-QC' => [
            ['FINAL-REJECT', 'Final rejection', 'percent', 'percentage', 'lower_is_better', '2', '35'],
            ['INSPECT-LEAD', 'Inspection lead time', 'hours', 'decimal', 'lower_is_better', '4', '35'],
            ['CA-CLOSURE', 'Corrective action closure', 'percent', 'percentage', 'higher_is_better', '90', '30'],
        ],
        'PROD-PACKING-LOGISTIC' => [
            ['PACK-ACC', 'Packing accuracy', 'percent', 'percentage', 'higher_is_better', '99', '40'],
            ['PACK-OUTPUT', 'Packing output per jam', 'pieces', 'decimal', 'higher_is_better', '1500', '35'],
            ['REPACK', 'Repacking rate', 'percent', 'percentage', 'lower_is_better', '2', '25'],
        ],
        'PROD-LOGISTIC' => [
            ['OTD', 'On Time Delivery', 'percent', 'percentage', 'higher_is_better', '95', '40'],
            ['OTIF', 'On Time In Full', 'percent', 'percentage', 'higher_is_better', '92', '35'],
            ['POD', 'Proof of delivery completion', 'percent', 'percentage', 'higher_is_better', '98', '25'],
        ],
        'PROD-HOT-CUT' => [
            ['OUTPUT-HOUR', 'Output per jam', 'pieces', 'decimal', 'higher_is_better', '1200', '40'],
            ['REJECT', 'Reject cutting', 'percent', 'percentage', 'lower_is_better', '2', '35'],
            ['SETUP', 'Setup time', 'minutes', 'decimal', 'lower_is_better', '20', '25'],
        ],
        'PROD-HANG-TAG' => [
            ['OUTPUT-HOUR', 'Output per jam', 'pieces', 'decimal', 'higher_is_better', '1000', '40'],
            ['FPY', 'First pass yield', 'percent', 'percentage', 'higher_is_better', '95', '35'],
            ['REWORK', 'Rework rate', 'percent', 'percentage', 'lower_is_better', '3', '25'],
        ],
        'PROD-FLEXO' => [
            ['OEE', 'OEE', 'percent', 'percentage', 'higher_is_better', '75', '40'],
            ['SUBSTRATE', 'Substrate waste', 'percent', 'percentage', 'lower_is_better', '4', '35'],
            ['COLOR', 'Color defect', 'count', 'integer', 'lower_is_better', '3', '25'],
        ],
    ];

    /**
     * Synthetic actual for one KPI in one period: a performance factor around
     * 100% of target that varies per team, person, KPI, and month, so scores
     * and rating bands spread out. Direction is respected.
     */
    public static function actual(string $target, string $direction, string $valueType, int $seed): string
    {
        // 0.78 … 1.12 in 0.02 steps, deterministic for the seed.
        $factor = 0.78 + (($seed * 37) % 18) * 0.02;
        $base = (float) $target;
        $value = $direction === 'lower_is_better' ? $base / max($factor, 0.5) : $base * $factor;

        if ($valueType === 'percentage') {
            $value = min($value, 100.0);
        }

        return in_array($valueType, ['integer'], true)
            ? (string) max(0, (int) round($value))
            : number_format(max($value, 0.0), 2, '.', '');
    }
}
