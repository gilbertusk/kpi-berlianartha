<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use App\Models\User;
use App\Modules\Accounting\Application\ArImportService;
use App\Modules\Accounting\Application\ArRowParser;
use App\Modules\Accounting\Infrastructure\Persistence\Models\ArSnapshot;
use App\Modules\Integration\Application\ExceptionRegister;
use App\Modules\Integration\Infrastructure\Persistence\Models\IntegrationRun;
use App\Modules\KpiGovernance\Infrastructure\Persistence\Models\KpiDefinition;
use App\Modules\Operations\Application\OperationalRecordService;
use App\Modules\Operations\Infrastructure\Persistence\Models\OperationalRecord;
use App\Modules\Organization\Infrastructure\Persistence\Models\Employee;
use App\Modules\Production\Application\PpicBoard;
use App\Modules\Production\Application\ProductionImportService;
use App\Modules\Production\Application\ProductionRowParser;
use App\Modules\Production\Domain\BatchKind;
use App\Modules\Production\Domain\PpicStatus;
use App\Modules\Production\Infrastructure\Persistence\Models\ProductionBatch;
use App\Modules\Quality\Application\NcrService;
use App\Modules\Quality\Infrastructure\Persistence\Models\QualityNcr;
use App\Modules\TeamReview\Application\ActionDraft;
use App\Modules\TeamReview\Application\CoachingNoteService;
use App\Modules\TeamReview\Application\IssueDraft;
use App\Modules\TeamReview\Application\TeamReviewService;
use App\Modules\TeamReview\Infrastructure\Persistence\Models\TeamReviewIssue;

/**
 * DEMO data for the operational modules: daily team review and corrective
 * actions, coaching notes, receivables, production / PPIC / warehouse,
 * quality NCRs, commercial records, and integration runs. Every module runs
 * through its own service with the acting account's permissions.
 */
final class DemoOperations
{
    public function __construct(
        private DemoContext $context,
        private TeamReviewService $teamReview,
        private CoachingNoteService $coaching,
        private ArImportService $receivables,
        private ProductionImportService $production,
        private PpicBoard $ppic,
        private NcrService $ncrs,
        private OperationalRecordService $records,
        private ExceptionRegister $exceptions,
    ) {}

    public function seed(): void
    {
        $this->teamReview();
        $this->receivables();
        $this->productionAndPpic();
        $this->quality();
        $this->commercialRecords();
        $this->integrations();
    }

    private function teamReview(): void
    {
        if (TeamReviewIssue::query()->where('problem', 'like', '[DEMO]%')->exists()) {
            return;
        }

        $leader = $this->context->user('dev.tl.woven');
        $actor = $this->context->actor($leader);
        $kpi = KpiDefinition::query()->where('code', 'DEMO-PROD-WOVEN-REJECT')->value('public_id');

        $issues = [
            ['[DEMO] Benang putus berulang pada mesin tenun M-03', 'machine', 'M-03', 'mesin-setting', 'Tension belum disetel ulang', 'dev.staff.woven', 2, 'high', 'done'],
            ['[DEMO] Warna label tidak sesuai standar pada WO-2611-014', 'work_order', 'WO-2611-014', 'material', 'Lot benang berbeda', 'demo.staff.woven2', 5, 'medium', 'progress'],
            ['[DEMO] Output shift malam di bawah rencana', 'shift', 'S3', 'manpower', 'Dua operator izin', 'demo.staff.woven3', -2, 'medium', 'open'],
        ];

        foreach ($issues as $index => [$problem, $contextType, $reference, $cause, $causeNote, $owner, $dueIn, $priority, $state]) {
            $issue = $this->teamReview->recordIssue($actor, $leader, new IssueDraft(
                unitId: $this->context->unitId('PROD-WOVEN'),
                reviewDate: $this->context->daysFromToday(-$index),
                problem: $problem,
                causeCode: $cause,
                causeNote: $causeNote,
                contextType: $contextType,
                contextReference: $reference,
                kpiDefinitionIds: $kpi === null ? [] : [$kpi],
            ));
            $ownerUser = $this->context->user($owner);
            $action = $this->teamReview->assignAction($actor, $leader, $issue->id, new ActionDraft(
                action: "Tindak lanjut: {$causeNote}",
                ownerUserId: $ownerUser->id,
                dueOn: $this->context->daysFromToday(max($dueIn, 0)),
                priority: $priority,
            ));

            if ($state === 'open') {
                continue;
            }

            $ownerActor = $this->context->actor($ownerUser);
            $action = $this->teamReview->start($ownerActor, $ownerUser, $action->id, $action->lock_version);

            if ($state === 'done') {
                $action = $this->teamReview->reportCompletion($ownerActor, $ownerUser, $action->id, $action->lock_version, '[DEMO] Tension sudah disetel ulang dan dicatat', 'DEMO-FOTO-001');
                $head = $this->context->user('dev.head.produksi');
                $action = $this->teamReview->verify($this->context->actor($head), $head, $action->id, $action->lock_version, '[DEMO] Hasil dicek di lantai produksi');
                $this->teamReview->close($this->context->actor($head), $head, $action->id, $action->lock_version);
            }
        }

        $staff = Employee::query()->where('employee_number', 'DEV-0302')->first();

        if ($staff !== null) {
            $this->coaching->add($actor, $leader, $staff->id, '[DEMO] Diskusi target output: fokus pada setup mesin awal shift.');
        }

        $this->context->info('[DEMO] Team review Woven: 3 masalah, corrective action di tiap status, 1 coaching note.');
    }

    private function receivables(): void
    {
        if (ArSnapshot::query()->where('source_system', DemoContext::SOURCE)->exists()) {
            return;
        }

        $leader = $this->context->user('dev.tl.ar');
        $asOf = $this->context->today();
        $day = fn (int $offset): string => $this->context->daysFromToday($offset);

        $rows = [
            "invoice,DEMO-INV-001,,C-101,[DEMO] PT Garmen Sejahtera,{$day(-20)},{$day(10)},IDR,48500000.00,,,Rina,Kirim pengingat,{$day(3)}",
            "invoice,DEMO-INV-002,,C-101,[DEMO] PT Garmen Sejahtera,{$day(-55)},{$day(-25)},IDR,31250000.00,,,Rina,Telepon finance customer,{$day(1)}",
            "invoice,DEMO-INV-003,,C-102,[DEMO] CV Busana Nusantara,{$day(-80)},{$day(-50)},IDR,12750000.00,disputed,Jumlah label kurang dari PO,Budi,Rekonsiliasi dengan Sales,{$day(2)}",
            "invoice,DEMO-INV-004,,C-103,[DEMO] PT Tekstil Mandiri,{$day(-110)},{$day(-80)},IDR,8900000.00,,,Budi,,",
            "invoice,DEMO-INV-005,,C-104,[DEMO] PT Fashion Prima,{$day(-140)},{$day(-110)},IDR,5600000.00,,,Budi,Eskalasi ke Head Accounting,{$day(5)}",
            "invoice,DEMO-INV-006,,C-105,[DEMO] PT Sepatu Andalan,{$day(-10)},{$day(20)},IDR,22300000.00,,,Rina,,",
            "allocation,DEMO-PAY-001,DEMO-INV-002,,,{$day(-5)},,IDR,15000000.00,,,,,",
            "allocation,DEMO-PAY-002,DEMO-INV-004,,,{$day(-3)},,IDR,4000000.00,,,,,",
            "tax_invoice,010.000-26.90000001,DEMO-INV-001,,,{$day(-19)},,,,approved,,,,",
            "tax_invoice,010.000-26.90000002,DEMO-INV-003,,,{$day(-79)},,,,rejected,NPWP customer belum valid,,,",
        ];

        $path = $this->context->csv(ArRowParser::COLUMNS, $rows);

        try {
            $snapshot = $this->receivables->stage($this->context->actor($leader), $leader, $this->context->unitId('ACC-AR'), DemoContext::SOURCE, $asOf, 'demo-piutang.csv', $path, 'csv');
            $this->receivables->commit($this->context->actor($leader), $leader, $snapshot->id);
        } finally {
            @unlink($path);
        }

        $this->context->info('[DEMO] Piutang: 6 invoice di semua bucket aging, 2 alokasi, 2 faktur pajak.');
    }

    private function productionAndPpic(): void
    {
        if (ProductionBatch::query()->where('source_system', DemoContext::SOURCE)->exists()) {
            return;
        }

        $yesterday = $this->context->daysFromToday(-1);
        $extracted = $this->context->today().' 06:00';
        $head = $this->context->user('dev.head.produksi');

        // Work orders (Admin PPIC).
        $this->load($this->context->user('demo.tl.ppic'), 'COMSUP-ADMIN-PPIC', BatchKind::WorkOrders, $yesterday, $extracted, [
            "WO-DEMO-101,SO-DEMO-01,C-101,LBL-WVN-001,WEAVE,M-01,24000,pcs,{$this->context->daysFromToday(-6)},{$this->context->daysFromToday(1)},{$this->context->daysFromToday(3)},ready,approved,normal",
            "WO-DEMO-102,SO-DEMO-01,C-101,LBL-WVN-002,WEAVE,M-02,12000,pcs,{$this->context->daysFromToday(-3)},{$this->context->daysFromToday(2)},{$this->context->daysFromToday(4)},partial,approved,normal",
            "WO-DEMO-103,SO-DEMO-02,C-102,TAG-HT-010,HANGTAG,HT-01,8000,pcs,{$this->context->daysFromToday(-8)},{$this->context->daysFromToday(-2)},{$this->context->daysFromToday(-1)},ready,approved,emergency",
            "WO-DEMO-104,SO-DEMO-03,C-103,LBL-FLX-020,FLEXO,F-01,30000,pcs,{$this->context->daysFromToday(1)},{$this->context->daysFromToday(6)},{$this->context->daysFromToday(8)},not_ready,pending,normal",
            "WO-DEMO-105,SO-DEMO-04,C-104,LBL-SCR-005,SCREEN,S-01,5000,pcs,{$this->context->daysFromToday(-1)},{$this->context->daysFromToday(3)},{$this->context->daysFromToday(5)},ready,not_required,normal",
        ]);

        // Production output, downtime, and waste (Woven).
        $this->load($head, 'PROD-WOVEN', BatchKind::Production, $yesterday, $extracted, [
            "output,DEMO-EV-1,WO-DEMO-101,LBL-WVN-001,WEAVE,M-01,OP-11,S1,{$yesterday} 08:00,,pcs,5200,120,40,,DF-WARNA,",
            "output,DEMO-EV-2,WO-DEMO-101,LBL-WVN-001,WEAVE,M-01,OP-12,S2,{$yesterday} 16:00,,pcs,4800,90,20,,,",
            "output,DEMO-EV-3,WO-DEMO-102,LBL-WVN-002,WEAVE,M-02,OP-13,S1,{$yesterday} 09:00,,pcs,3100,60,0,,,",
            "downtime,DEMO-EV-4,,,,M-02,,,{$yesterday} 11:00,{$yesterday} 11:40,,,,,,,RC-MECH",
            "waste,DEMO-EV-5,WO-DEMO-101,,,M-01,,,{$yesterday} 13:00,,kg,,,,4.5,,RW-SISA",
        ]);

        // Packing, delivery, and warehouse stock.
        $this->load($head, 'PROD-PACKING-LOGISTIC', BatchKind::Packing, $yesterday, $extracted, [
            "DEMO-PK-1,WO-DEMO-103,TAG-HT-010,{$yesterday} 10:00,S1,pcs,7800,40,",
        ]);
        $this->load($head, 'PROD-LOGISTIC', BatchKind::Delivery, $yesterday, $extracted, [
            "DEMO-DO-1,WO-DEMO-103,C-102,{$yesterday},pcs,7800,{$yesterday},DEMO-POD-1",
            "DEMO-DO-2,WO-DEMO-101,C-101,{$yesterday},pcs,9500,,",
        ]);
        $this->load($head, 'PROD-WAREHOUSE', BatchKind::Warehouse, $yesterday, $extracted, [
            'RM-A1,raw_material,BENANG-POLY-01,L-2611,kg,820.5',
            'RM-A2,raw_material,BENANG-POLY-02,L-2612,kg,140',
            'WIP-1,work_in_process,LBL-WVN-001,,pcs,10000',
            'FG-1,finished_goods,LBL-WVN-001,,pcs,9500',
            'QR-1,reject_quarantine,LBL-WVN-001,,pcs,210',
            'SC-1,scrap,BENANG-POLY-01,,kg,4.5',
        ]);

        // PPIC board movements.
        $ppicLeader = $this->context->user('demo.tl.ppic');
        $actor = $this->context->actor($ppicLeader);
        $this->ppic->move($actor, $ppicLeader, 'WO-DEMO-101', null, PpicStatus::ReadyForProduction);
        $this->ppic->move($actor, $ppicLeader, 'WO-DEMO-101', PpicStatus::ReadyForProduction, PpicStatus::InProduction);
        $this->ppic->move($actor, $ppicLeader, 'WO-DEMO-102', null, PpicStatus::WaitingMaterial);
        $this->ppic->move($actor, $ppicLeader, 'WO-DEMO-103', null, PpicStatus::ReadyToDeliver, '[DEMO] Order emergency, dikejar untuk pengiriman');
        $this->ppic->move($actor, $ppicLeader, 'WO-DEMO-104', null, PpicStatus::WaitingDesign);

        $this->context->info('[DEMO] Produksi: work order, output Woven, packing, pengiriman, stok gudang, dan board PPIC.');
    }

    private function quality(): void
    {
        if (QualityNcr::query()->where('source_reference', 'like', 'DEMO-%')->exists()) {
            return;
        }

        $qc = $this->context->user('demo.tl.qc');
        $woven = $this->context->user('dev.tl.woven');
        $yesterday = $this->context->daysFromToday(-1);

        $this->load($qc, 'PROD-QC', BatchKind::Inspection, $yesterday, $this->context->today().' 06:00', [
            "DEMO-INS-1,in_process,{$yesterday} 09:00,WO-DEMO-101,LBL-WVN-001,L-2611,,pcs,1000,960,40,DEMO-WARNA",
            "DEMO-INS-2,final,{$yesterday} 14:00,WO-DEMO-103,TAG-HT-010,L-2615,,pcs,500,500,0,",
            "DEMO-INS-3,incoming,{$yesterday} 08:00,,BENANG-POLY-02,L-2612,SUP-07,kg,140,128,12,DEMO-UKURAN",
        ]);

        $actor = $this->context->actor($qc);
        $base = [
            'owner_user_id' => $qc->id,
            'pic_user_id' => $qc->id,
            'due_date' => $this->context->daysFromToday(3),
        ];

        // Closed NCR: full lifecycle.
        $closed = $this->ncrs->raise($actor, $qc, [...$base,
            'responsible_unit' => 'PROD-WOVEN', 'source_type' => 'inspection', 'source_reference' => 'DEMO-INS-1',
            'description' => '[DEMO] Warna label bergeser dari standar', 'category_code' => 'DEMO-WARNA', 'severity' => 'DEMO-MAYOR',
            'work_order' => 'WO-DEMO-101', 'product_code' => 'LBL-WVN-001', 'lot' => 'L-2611', 'unit' => 'pcs', 'quantity' => '40',
        ]);
        $closed = $this->advance($closed, $qc, ['content' => '[DEMO] Temuan dicatat dari inspeksi in-process', 'next_pic_user_id' => $woven->id]);   // TEMUAN → CONTAINMENT
        $closed = $this->advance($closed, $woven, ['content' => '[DEMO] Lot L-2611 ditahan', 'next_pic_user_id' => $woven->id]);                       // → ROOT_CAUSE
        $closed = $this->advance($closed, $woven, ['content' => '[DEMO] Benang dari supplier berbeda', 'root_cause_method' => 'DEMO-5WHY', 'next_pic_user_id' => $woven->id]); // → CORRECTIVE_ACTION
        $closed = $this->advance($closed, $woven, ['content' => '[DEMO] Sortir lot dan kunci kode benang di BOM', 'next_pic_user_id' => $qc->id]);     // → VERIFICATION
        $this->advance($closed, $qc, ['content' => '[DEMO] Verifikasi 3 lot berikutnya sesuai', 'evidence_reference' => 'DEMO-QC-REKAMAN-01']);

        // Open NCRs at different stages.
        $complaint = $this->ncrs->raise($actor, $qc, [...$base,
            'responsible_unit' => 'PROD-WOVEN', 'source_type' => 'complaint', 'source_reference' => 'DEMO-CMP-001',
            'description' => '[DEMO] Customer menemukan jahitan tepi label lepas', 'category_code' => 'DEMO-JAHITAN', 'severity' => 'DEMO-KRITIS',
            'detected_at' => $this->context->daysFromToday(-2).' 10:30',
        ]);
        $this->advance($complaint, $qc, ['content' => '[DEMO] Stok di gudang customer ditukar', 'next_pic_user_id' => $woven->id]);

        $this->ncrs->raise($actor, $qc, [...$base,
            'responsible_unit' => 'PROD-QC', 'source_type' => 'inspection', 'source_reference' => 'DEMO-INS-3',
            'description' => '[DEMO] Benang dari supplier di luar toleransi ukuran', 'category_code' => 'DEMO-UKURAN', 'severity' => 'DEMO-MINOR',
        ]);

        $this->context->info('[DEMO] Mutu: 3 inspeksi QC, 3 NCR (1 closed, 2 berjalan).');
    }

    private function commercialRecords(): void
    {
        if (OperationalRecord::query()->where('organization_unit_id', $this->context->unitId('COMSUP-DESIGN-A'))->exists()) {
            return;
        }

        $design = $this->context->user('demo.tl.design');
        $costing = $this->context->user('demo.tl.costing');

        foreach ([[1, 'internal_error', 'Salah ukuran font barcode'], [2, 'customer_change', 'Customer mengganti warna logo'], [3, 'sales_change', 'Sales menambah teks komposisi']] as [$number, $category, $description]) {
            $this->records->record($this->context->actor($design), $design, 'design_revision', 'COMSUP-DESIGN-A', $this->context->daysFromToday(-$number), [
                'job_reference' => 'JOB-DEMO-077', 'revision_number' => (string) $number, 'category' => $category, 'description' => "[DEMO] {$description}",
            ]);
        }

        foreach ([['material', '1250000', '1312500'], ['machine_time', '450000', '420000'], ['labor', '300000', '330000']] as [$component, $estimated, $actual]) {
            $this->records->record($this->context->actor($costing), $costing, 'costing_comparison', 'COMSUP-RND-COSTING', $this->context->daysFromToday(-2), [
                'costing_reference' => 'CST-DEMO-12', 'costing_version' => 'V2', 'bom_reference' => 'BOM-DEMO-12', 'routing_reference' => 'RT-DEMO-12',
                'production_reference' => 'WO-DEMO-101', 'component' => $component, 'measure_unit' => 'IDR', 'estimated' => $estimated, 'actual' => $actual,
            ]);
        }

        $this->context->info('[DEMO] Commercial: 3 revisi design, 3 komponen costing vs aktual.');
    }

    private function integrations(): void
    {
        if (IntegrationRun::query()->where('file_name', 'like', 'demo-%')->exists()) {
            return;
        }

        $committed = IntegrationRun::query()->create([
            'connection' => 'mes-production', 'mode' => IntegrationRun::INBOUND, 'file_name' => 'demo-mes-production.csv', 'status' => IntegrationRun::COMMITTED,
            'row_count' => 5, 'accepted_count' => 5, 'rejected_count' => 0, 'duplicate_count' => 0, 'reconciled' => true,
            'reconciliation' => ['rows' => ['manifest' => 5, 'batch' => 5, 'difference' => 0]],
            'started_at' => now()->subHours(6), 'finished_at' => now()->subHours(6)->addMinutes(2),
        ]);
        $failed = IntegrationRun::query()->create([
            'connection' => 'wms-stock', 'mode' => IntegrationRun::INBOUND, 'file_name' => 'demo-wms-stock.csv', 'status' => IntegrationRun::STAGED,
            'row_count' => 6, 'accepted_count' => 4, 'rejected_count' => 2, 'duplicate_count' => 0, 'reconciled' => false,
            'reconciliation' => ['rows' => ['manifest' => 6, 'batch' => 4, 'difference' => -2]],
            'started_at' => now()->subHours(3), 'finished_at' => now()->subHours(3)->addMinute(),
        ]);
        unset($committed);

        $this->exceptions->record($failed, 'wms-stock', 'rows_rejected', '[DEMO] 2 baris ditolak: kategori lokasi tidak dikenal pada baris 4 dan 6.');
        $this->exceptions->record(null, 'erp-receivables', 'reconciliation_difference', '[DEMO] Total invoice manifest berbeda 0,01 dari batch.');

        $this->context->info('[DEMO] Integrasi: 2 run (1 committed, 1 dengan selisih) dan 2 exception.');
    }

    /**
     * @param  list<string>  $rows
     */
    private function load(User $by, string $unitCode, BatchKind $kind, string $coverageDate, string $extractedAt, array $rows): void
    {
        $path = $this->context->csv(ProductionRowParser::COLUMNS[$kind->value], $rows);
        $actor = $this->context->actor($by);

        try {
            $batch = $this->production->stage($actor, $by, $this->context->unitId($unitCode), $kind, DemoContext::SOURCE, $coverageDate, $extractedAt, "demo-{$kind->value}.csv", $path, 'csv');
            $this->production->commit($actor, $by, $batch->id);
        } finally {
            @unlink($path);
        }
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function advance(QualityNcr $ncr, User $by, array $input): QualityNcr
    {
        $ncr->refresh();

        return $this->ncrs->advance($this->context->actor($by), $by, $ncr->id, $ncr->lock_version, [
            'next_due_date' => $this->context->daysFromToday(4),
            ...$input,
        ]);
    }
}
