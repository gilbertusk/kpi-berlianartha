<?php

declare(strict_types=1);

use App\Models\User;

it('shows an honest empty dashboard to an account without any KPI data', function (): void {
    $this->actingAs(User::factory()->create());

    $this->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Belum ada periode yang dapat ditampilkan')
        ->assertSee('Tidak ada angka contoh yang ditampilkan')
        ->assertSee('Lewati ke konten utama')
        ->assertSee('<main id="main-content"', escape: false);
});

it('renders the main navigation and hides Administration from accounts without an admin capability', function (): void {
    $this->actingAs(User::factory()->create());

    $response = $this->get(route('dashboard'))->assertOk();

    foreach (config('navigation.main') as $item) {
        if ($item['ability'] === null) {
            $response->assertSee($item['label'])
                ->assertSee(route($item['route']), escape: false);
        } else {
            $response->assertDontSee(route($item['route']), escape: false);
        }
    }

    expect(array_column(config('navigation.main'), 'label'))
        ->toBe(['Dashboard', 'KPI', 'Periode & Target', 'Aktual', 'Scorecard', 'Approval', 'Tim', 'Tinjauan Harian Tim', 'Piutang', 'Board PPIC', 'Produksi', 'NCR & CAPA', 'Catatan Operasional', 'Integrasi', 'Notifikasi', 'Laporan', 'Administrasi'])
        ->and(collect(config('navigation.main'))->firstWhere('label', 'Periode & Target')['ability'])
        ->toBe('periods.view')
        ->and(collect(config('navigation.main'))->firstWhere('label', 'Scorecard')['ability'])
        ->toBe('scorecards.view')
        ->and(collect(config('navigation.main'))->firstWhere('label', 'Approval')['ability'])
        ->toBe('approvals.view')
        ->and(collect(config('navigation.main'))->firstWhere('label', 'Laporan')['ability'])
        ->toBe('reports.view')
        ->and(collect(config('navigation.main'))->firstWhere('label', 'Administrasi')['ability'])
        ->toBe('administration.view');
});

it('requires a verified email before opening the dashboard', function (): void {
    $this->actingAs(User::factory()->unverified()->create());

    $this->get(route('dashboard'))->assertRedirect(route('verification.notice'));
});
