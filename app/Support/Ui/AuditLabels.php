<?php

declare(strict_types=1);

namespace App\Support\Ui;

/**
 * Indonesian wording for audit actions and changed fields shown in on-page
 * history. Display only: the audit log and its exports keep the raw action
 * codes and keys, which remain the evidence of record.
 */
final class AuditLabels
{
    private const ACTIONS = [
        'assessment_period.created' => 'Periode dibuat',
        'assessment_period.draft_updated' => 'Periode draft diubah',
        'assessment_period.opened' => 'Periode dibuka',
        'assessment_period.progress_started' => 'Pengisian aktual dimulai',
        'assessment_period.status_changed' => 'Status periode berubah',
        'assessment_period.deadline_rescheduled' => 'Deadline dijadwalkan ulang',
        'workflow.reviews_opened' => 'Approval scorecard dibuka',
        'scorecard.calculation_run' => 'Scorecard dihitung',
        'scorecard.calculated' => 'Scorecard dihitung',
        'scorecard.exported' => 'Scorecard diekspor',
        'kpi_definition.created' => 'Draft KPI dibuat',
        'kpi_definition.draft_updated' => 'Draft KPI diubah',
        'kpi_definition.version_started' => 'Versi KPI baru dibuat',
        'kpi_definition.submitted' => 'KPI diajukan untuk review',
        'kpi_definition.returned' => 'KPI dikembalikan',
        'kpi_definition.withdrawn' => 'Pengajuan KPI ditarik',
        'kpi_definition.published' => 'KPI dipublish',
        'kpi_definition.retired' => 'KPI dihentikan',
        'kpi_template.created' => 'Template dibuat',
        'kpi_template.draft_updated' => 'Draft template diubah',
        'kpi_template.version_started' => 'Versi template baru dibuat',
        'kpi_template.item_added' => 'KPI ditambahkan ke template',
        'kpi_template.item_updated' => 'KPI di template diubah',
        'kpi_template.item_moved' => 'Urutan KPI di template diubah',
        'kpi_template.item_removed' => 'KPI dihapus dari template',
        'kpi_template.submitted' => 'Template diajukan untuk review',
        'kpi_template.returned' => 'Template dikembalikan',
        'kpi_template.withdrawn' => 'Pengajuan template ditarik',
        'kpi_template.published' => 'Template dipublish',
        'kpi_template.retired' => 'Template dihentikan',
        'target.draft_created' => 'Target draft dibuat',
        'target.draft_updated' => 'Target draft diubah',
        'target.submitted' => 'Target diajukan',
        'target.approved' => 'Target disetujui',
        'target.returned' => 'Target dikembalikan',
        'target.revision_drafted' => 'Revisi target dibuat',
        'target_import.staged' => 'File target diunggah',
        'target_import.committed' => 'Import target disimpan',
        'target_import.discarded' => 'Import target dibatalkan',
        'actual.draft_created' => 'Aktual draft dibuat',
        'actual.draft_updated' => 'Aktual draft diubah',
        'actual.submitted' => 'Aktual diajukan',
        'actual.verified' => 'Aktual diverifikasi',
        'actual.rejected' => 'Aktual ditolak',
        'actual.corrected' => 'Aktual dikoreksi',
        'actual_import.staged' => 'File aktual diunggah',
        'actual_import.committed' => 'Import aktual disimpan',
        'actual_import.discarded' => 'Import aktual dibatalkan',
        'evidence.attached' => 'Bukti dilampirkan',
        'evidence.removed' => 'Bukti dilepas',
        'evidence.downloaded' => 'Bukti diunduh',
        'scorecard_review.reviewed' => 'Scorecard direview',
        'scorecard_review.calibrated' => 'Scorecard dikalibrasi',
        'scorecard_review.final_approved' => 'Approval final diberikan',
        'scorecard_review.returned' => 'Scorecard dikembalikan',
        'scorecard_review.resubmitted' => 'Scorecard diajukan ulang',
        'scorecard_review.recalculated' => 'Scorecard dihitung ulang',
        'correction.requested' => 'Koreksi diminta',
        'correction.approved' => 'Koreksi disetujui',
        'correction.rejected' => 'Koreksi ditolak',
        'correction.cancelled' => 'Koreksi dibatalkan',
    ];

    private const FIELDS = [
        'status' => 'Status',
        'code' => 'Kode',
        'name' => 'Nama',
        'period_type' => 'Tipe periode',
        'starts_on' => 'Mulai',
        'ends_on' => 'Selesai',
        'assignment_reference_date' => 'Tanggal acuan penugasan',
        'organization_unit_id' => 'Unit',
        'notes' => 'Catatan',
        'note' => 'Catatan',
        'deadlines' => 'Deadline',
        'deadline' => 'Deadline',
        'stage' => 'Tahap',
        'employees' => 'Jumlah pegawai',
        'units' => 'Jumlah unit',
        'covered' => 'Tercakup template',
        'not_covered' => 'Tidak tercakup template',
        'approver_gaps' => 'Tahap tanpa approver',
        'reviews' => 'Jumlah scorecard',
        'created' => 'Baru',
        'unchanged' => 'Tidak berubah',
        'complete' => 'Lengkap',
        'incomplete' => 'Belum lengkap',
        'subjects' => 'Jumlah subjek',
        'policy' => 'Aturan penilaian',
        'engine_version' => 'Versi mesin hitung',
        'version' => 'Versi',
        'version_number' => 'Versi',
        'value' => 'Nilai',
        'target_value' => 'Nilai target',
        'reason' => 'Alasan',
        'change_reason' => 'Alasan perubahan',
        'is_late' => 'Terlambat',
        'late_reason' => 'Alasan terlambat',
        'reject_reason' => 'Alasan ditolak',
        'effective_from' => 'Berlaku mulai',
        'effective_until' => 'Berlaku sampai',
        'weight' => 'Bobot',
        'position' => 'Urutan',
        'rows' => 'Jumlah baris',
        'accepted' => 'Diterima',
        'rejected' => 'Ditolak',
        'file' => 'File',
        'file_name' => 'Nama file',
        'evidence_id' => 'ID bukti',
    ];

    public static function action(?string $action): string
    {
        if ($action === null || $action === '') {
            return DisplayFormat::EMPTY;
        }

        return self::ACTIONS[$action] ?? self::humanize($action);
    }

    public static function field(string $key): string
    {
        return self::FIELDS[$key] ?? self::humanize($key);
    }

    /**
     * A changed value as plain text: booleans as Ya/Tidak, empty lists as a dash.
     */
    public static function value(mixed $value): string
    {
        return match (true) {
            $value === null, $value === '', $value === [] => DisplayFormat::EMPTY,
            is_bool($value) => $value ? 'Ya' : 'Tidak',
            is_scalar($value) => (string) $value,
            default => (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        };
    }

    /**
     * Fallback for codes without a label yet: "kpi_template.item_added" → "Kpi template item added".
     */
    private static function humanize(string $code): string
    {
        $words = trim(str_replace(['.', '_'], ' ', $code));

        return $words === '' ? $code : ucfirst($words);
    }
}
