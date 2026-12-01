<?php

namespace Tests\Feature\RiskManagement;

use App\Models\RiskIncident;
use App\Models\RiskIncidentEvidence;
use App\Models\RiskItem;
use App\Models\RiskJob;
use App\Models\RiskStage;
use App\Models\RiskWorksheet;
use App\Models\SubUnit;
use App\Models\Unit;
use App\Models\User;
use App\Services\RiskManagement\RiskEvidenceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RiskWorksheetHierarchyAndLifecycleTest extends TestCase
{
    use RefreshDatabase;

    protected Unit $unitPDE;
    protected SubUnit $subUnitPDE;
    protected User $riskOperator;

    protected function setUp(): void
    {
        parent::setUp();

        $this->unitPDE = Unit::create(['code' => 'PDE', 'name' => 'Instalasi PDE', 'is_active' => true]);
        $this->subUnitPDE = SubUnit::create([
            'unit_id' => $this->unitPDE->id,
            'code' => 'PDE01',
            'name' => 'Sub-Unit PDE',
            'is_active' => true,
        ]);

        $this->riskOperator = User::factory()->create([
            'name' => 'PIC Risiko PDE',
            'role' => 'Operator',
            'unit_id' => $this->unitPDE->id,
            'sub_unit_id' => $this->subUnitPDE->id,
            'can_manage_risk' => true,
            'is_active' => true,
        ]);
    }

    public function test_full_outline_hierarchy_crud_scoring_and_exports(): void
    {
        // 1. Buat Kertas Kerja 2026 (# Sub Unit)
        $this->actingAs($this->riskOperator)
            ->post(route('risk-management.worksheets.store'), [
                'year' => 2026,
                'title' => 'Manajemen Risiko PDE 2026',
            ])
            ->assertRedirect();

        $worksheet = RiskWorksheet::where('sub_unit_id', $this->subUnitPDE->id)->where('year', 2026)->firstOrFail();

        // 2. Tambah > 1 Pekerjaan (## Pekerjaan1, Pekerjaan2)
        $this->actingAs($this->riskOperator)->post(route('risk-management.jobs.store', $worksheet), ['name' => 'Pemeliharaan Server & SIMRS']);
        $this->actingAs($this->riskOperator)->post(route('risk-management.jobs.store', $worksheet), ['name' => 'Dukungan Jaringan Ruangan']);

        $this->assertSame(2, $worksheet->jobs()->count());
        $job1 = $worksheet->jobs()->first();

        // 3. Tambah > 1 Tahap pada Pekerjaan 1 beserta beberapa Risiko awal sekaligus (1 Pekerjaan : N Tahap, 1 Tahap : N Risiko)
        $this->actingAs($this->riskOperator)->post(route('risk-management.stages.store', $job1), [
            'name' => 'Monitoring Suhu & Daya Ruang Server',
            'initial_risks' => [
                ['risk_statement' => 'Server overheat karena AC mati', 'is_controllable' => '1'],
                ['risk_statement' => 'Pemadaman listrik PLN berkepanjangan', 'is_controllable' => '0'],
            ],
        ])->assertSessionHasNoErrors();

        $this->actingAs($this->riskOperator)->post(route('risk-management.stages.store', $job1), [
            'name' => 'Backup Database Harian',
        ])->assertSessionHasNoErrors();

        $this->assertSame(2, $job1->stages()->count());
        $stage1 = $job1->stages()->first();
        $this->assertSame(2, $stage1->riskItems()->count());

        // Tambah risiko ke-3 di Tahap 1
        $this->actingAs($this->riskOperator)->post(route('risk-management.risks.store', $stage1), [
            'risk_statement' => 'Kerusakan harddisk array RAID',
            'is_controllable' => '1',
        ])->assertSessionHasNoErrors();

        $this->assertSame(3, $stage1->riskItems()->count());
        /** @var RiskItem $risk1 */
        $risk1 = $stage1->riskItems()->first();
        $this->assertTrue($risk1->is_controllable);

        // 4. Tab 1: Sync Sebab (Internal/Eksternal) & Dampak + Skoring Tabel 9 + Pihak Terdampak
        // Validasi sumber harus Internal/Eksternal
        $this->actingAs($this->riskOperator)->put(route('risk-management.risks.analysis.sync', $risk1), [
            'causes' => [
                ['cause_description' => 'Tes sumber invalid', 'source' => 'Lainnya'],
            ],
        ])->assertSessionHasErrors('causes.0.source');

        $this->actingAs($this->riskOperator)->put(route('risk-management.risks.analysis.sync', $risk1), [
            'causes' => [
                ['cause_description' => 'Sensor suhu tidak dikalibrasi', 'source' => 'Internal'],
                ['cause_description' => 'Suhu lingkungan gedung tinggi', 'source' => 'Eksternal'],
            ],
            'impacts' => [
                [
                    'impact_description' => 'Layanan SIMRS melambat sementara',
                    'impact_scale' => 3, // Moderat
                    'likelihood_scale' => 2, // Jarang terjadi -> Tabel 9 = 10 (Rendah)
                    'affected_parties' => ['Petugas Loket', 'Perawat Poli'],
                ],
                [
                    'impact_description' => 'Downtime total pelayanan pasien',
                    'impact_scale' => 4, // Signifikan
                    'likelihood_scale' => 4, // Sering terjadi -> Tabel 9 = 19 (Tinggi)
                    'affected_parties' => ['Pasien', 'Dokter', 'Manajemen RS'],
                ],
            ],
        ])->assertSessionHasNoErrors();

        $risk1->refresh();
        $this->assertSame(2, $risk1->causes()->count());
        $this->assertSame(2, $risk1->impacts()->count());
        $this->assertSame(10, $risk1->impacts()->orderBy('order')->first()->risk_score);
        $this->assertSame(19, $risk1->highest_risk_score);
        $this->assertSame('Tinggi', $risk1->highest_risk_level);
        $this->assertSame(5, $risk1->impacts->sum(fn($i) => $i->affectedParties()->count()));

        // 5. Tab 2: Sync Pengendalian Yang Sudah Ada & Celah Pengendalian
        $this->actingAs($this->riskOperator)->put(route('risk-management.risks.controls.sync', $risk1), [
            'existing_controls' => ['Sudah tersedia dua unit AC bergantian', 'Pengecekan suhu pagi hari'],
            'control_gaps' => ['Belum ada alarm suhu otomatis ke WhatsApp teknisi'],
        ])->assertSessionHasNoErrors();

        $this->assertSame(2, $risk1->existingControls()->count());
        $this->assertSame(1, $risk1->controlGaps()->count());

        // 6. Tab 3: Sync RTP + Media/Sarana Komunikasi + Penyedia & Penerima Informasi
        $this->actingAs($this->riskOperator)->put(route('risk-management.risks.treatments.sync', $risk1), [
            'treatment_plans' => [
                [
                    'action_plan' => 'Pemasangan sensor suhu IoT dan integrasi notifikasi WA',
                    'execution_time_label' => 'Triwulan I 2026',
                    'progress_status' => 'in_progress',
                    'communications' => [
                        [
                            'communication_media' => 'Rapat Koordinasi Instalasi PDE & IPSRS',
                            'execution_type' => 'date_range',
                            'execution_date' => '2026-02-01',
                            'execution_end_date' => '2026-02-05',
                            'providers' => ['Kepala Sub-Unit PDE', 'Teknisi Jaringan'],
                            'receivers' => ['Kepala IPSRS', 'Bidang Penunjang'],
                        ],
                        [
                            'communication_media' => 'Nota Dinas SOP Pemeliharaan AC',
                            'execution_type' => 'period',
                            'execution_time_label' => 'Minggu Pertama Maret 2026',
                            'providers' => ['Admin PDE'],
                            'receivers' => ['Seluruh Staf PDE'],
                        ],
                    ],
                ],
            ],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(1, $risk1->treatmentPlans()->count());
        $rtp1 = $risk1->treatmentPlans()->first();
        $this->assertSame(2, $rtp1->communications()->count());
        $this->assertSame(2, $rtp1->communications()->first()->providers()->count());
        $this->assertSame(2, $rtp1->communications()->first()->receivers()->count());

        // 7. Tab 4: Pemantauan 1..N (berlapis)
        $this->actingAs($this->riskOperator)->put(route('risk-management.risks.monitorings.sync', $risk1), [
            'monitorings' => [
                [
                    'monitoring_method' => 'Cek log suhu harian ruang server',
                    'responsible_name' => 'Kepala Sub-Unit PDE',
                    'execution_time_label' => 'Setiap Hari',
                ],
                [
                    'monitoring_method' => 'Audit triwulanan pemeliharaan AC bersama IPSRS',
                    'responsible_name' => 'Tim Mutu & K3RS',
                    'execution_time_label' => 'Per Triwulan',
                ],
            ],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(2, $risk1->monitorings()->count());

        // 8. Tab 5: Kejadian Aktual (WaktuKejadian + Sebab1..2 + Dampak1..2 + LinkDataDukung + Tindak Lanjut)
        $cause1 = $risk1->causes()->first();
        $impact1 = $risk1->impacts()->first();

        $this->actingAs($this->riskOperator)->post(route('risk-management.incidents.store', $risk1), [
            'occurred_at' => '2026-03-10 14:30:00',
            'occurred_time_label' => 'Siang hari saat beban puncak',
            'incident_causes' => [
                ['risk_cause_id' => $cause1->id, 'description' => $cause1->cause_description],
                ['risk_cause_id' => '', 'description' => 'Kipas exhaust terputus sementara'],
            ],
            'incident_impacts' => [
                ['risk_impact_id' => $impact1->id, 'description' => $impact1->impact_description],
                ['risk_impact_id' => '', 'description' => 'Restart 2 switch distribusi'],
            ],
            'evidence_links' => [
                ['title' => 'Log Suhu & Foto Termometer', 'url' => 'https://drive.google.com/file/d/sample-log-123/view'],
                ['title' => 'Berita Acara Penanganan', 'url' => 'https://drive.google.com/file/d/sample-ba-456/view'],
            ],
            'follow_up_description' => 'Pembersihan filter AC dan reset sensor suhu ruangan.',
        ])->assertRedirect()->assertSessionHasNoErrors();

        /** @var RiskIncident $incident */
        $incident = $risk1->incidents()->firstOrFail();
        $this->assertSame(2, $incident->causes()->count());
        $this->assertSame(2, $incident->impacts()->count());
        $this->assertSame(2, $incident->linkEvidences()->count());
        $this->assertSame('link', $incident->evidences()->first()->evidence_type);

        // Uji abstraksi RiskEvidenceService siap multi-file upload tanpa menghapus link existing
        Storage::fake('public');
        $evidenceService = app(RiskEvidenceService::class);
        $uploaded = $evidenceService->attachUploadedFiles($incident, [
            UploadedFile::fake()->create('laporan_kejadian.pdf', 100, 'application/pdf'),
            UploadedFile::fake()->create('foto_rack_server.jpg', 50, 'image/jpeg'),
        ], $this->riskOperator->id);

        $this->assertCount(2, $uploaded);
        $this->assertSame(2, $incident->linkEvidences()->count());
        $this->assertSame(2, $incident->fileEvidences()->count());
        $this->assertSame(4, $incident->evidences()->count());

        // 9. Verifikasi render Halaman Detail 5 Tab & Workspace Kertas Kerja
        $this->actingAs($this->riskOperator)
            ->get(route('risk-management.worksheets.show', $worksheet))
            ->assertOk()
            ->assertSee('Pemeliharaan Server & SIMRS')
            ->assertSee('Monitoring Suhu & Daya Ruang Server')
            ->assertSee('Server overheat karena AC mati');

        $this->actingAs($this->riskOperator)
            ->get(route('risk-management.risks.show', ['riskItem' => $risk1, 'tab' => 'incidents']))
            ->assertOk()
            ->assertSee('Server overheat karena AC mati')
            ->assertSee('Log Suhu & Foto Termometer');

        // 10. Update Kejadian Aktual via endpoint update
        $this->actingAs($this->riskOperator)->put(route('risk-management.incidents.update', $incident), [
            'occurred_time_label' => 'Siang hari diperbarui',
            'incident_causes' => [['description' => 'Sensor kalibrasi ulang']],
            'incident_impacts' => [['description' => 'Layanan kembali normal']],
            'evidence_links' => [['title' => 'Laporan Final', 'url' => 'https://drive.google.com/file/d/final-report/view']],
            'follow_up_description' => 'Tindak lanjut selesai.',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame('Tindak lanjut selesai.', $incident->fresh()->follow_up_description);

        // 11. Filter Matriks Index 5x5 (Tabel 9) & Exports (HTML Print, PDF, CSV)
        $this->actingAs($this->riskOperator)
            ->get(route('risk-management.index', ['matrix_impact' => 4, 'matrix_likelihood' => 4]))
            ->assertOk()
            ->assertSee('Server overheat karena AC mati');

        $this->actingAs($this->riskOperator)
            ->get(route('risk-management.worksheets.pdf', ['worksheet' => $worksheet, 'format' => 'html']))
            ->assertOk()
            ->assertSee('Server overheat karena AC mati')
            ->assertSee('https://drive.google.com/file/d/final-report/view');

        $pdfResponse = $this->actingAs($this->riskOperator)
            ->get(route('risk-management.worksheets.pdf', $worksheet));
        $pdfResponse->assertOk();
        $pdfResponse->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', (string) $pdfResponse->getContent());

        $csvResponse = $this->actingAs($this->riskOperator)
            ->get(route('risk-management.worksheets.csv', $worksheet));
        $csvResponse->assertOk();
        $csvContent = $csvResponse->streamedContent();
        $this->assertStringContainsString('Pemeliharaan Server & SIMRS', $csvContent);
        $this->assertStringContainsString('Server overheat karena AC mati', $csvContent);
        $this->assertStringContainsString('19', $csvContent);

        // 10. Clone ke Tahun 2027 (menyalin struktur, tidak menyalin RiskIncident aktual)
        $this->actingAs($this->riskOperator)->post(route('risk-management.worksheets.store'), ['year' => 2027]);
        $worksheet2027 = RiskWorksheet::where('sub_unit_id', $this->subUnitPDE->id)->where('year', 2027)->firstOrFail();

        $this->actingAs($this->riskOperator)
            ->post(route('risk-management.worksheets.clone', $worksheet2027), [
                'source_worksheet_id' => $worksheet->id,
            ])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $this->assertSame(2, $worksheet2027->jobs()->count());
        $clonedRisk1 = $worksheet2027->jobs()->first()->stages()->first()->riskItems()->first();
        $this->assertSame('Server overheat karena AC mati', $clonedRisk1->risk_statement);
        $this->assertSame(2, $clonedRisk1->causes()->count());
        $this->assertSame(2, $clonedRisk1->impacts()->count());
        $this->assertSame(2, $clonedRisk1->monitorings()->count());
        $this->assertSame(0, $clonedRisk1->incidents()->count());
    }
}
