<?php

namespace Tests\Feature\Innovations;

use App\Models\ApiClient;
use App\Models\Innovation;
use App\Models\InnovationCollaboration;
use App\Models\InnovationDocument;
use App\Models\User;
use Database\Seeders\InnovationInitialSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class InnovationManagementAndPublicApiTest extends TestCase
{
    use RefreshDatabase;

    protected function makeAdmin(): User
    {
        return User::factory()->create([
            'role' => 'Administrator',
            'is_active' => true,
        ]);
    }

    protected function makeOperator(array $menuPermissions = []): User
    {
        return User::factory()->create([
            'role' => 'Operator',
            'is_active' => true,
            'menu_permissions' => $menuPermissions,
        ]);
    }

    public function test_access_control_allows_admin_and_delegated_user_but_blocks_unauthorized_operator(): void
    {
        $admin = $this->makeAdmin();
        $unauthorizedOperator = $this->makeOperator([]);
        $delegatedOperator = $this->makeOperator(['innovations_manage']);

        $this->actingAs($unauthorizedOperator)
            ->get(route('admin.innovations.index'))
            ->assertForbidden();

        $this->actingAs($admin)
            ->get(route('admin.innovations.index'))
            ->assertOk()
            ->assertSee('Bank Inovasi');

        $this->actingAs($delegatedOperator)
            ->get(route('admin.innovations.index'))
            ->assertOk()
            ->assertSee('Bank Inovasi');
    }

    public function test_centralized_feature_name_config_updates_ui_delegation_and_api_dynamically(): void
    {
        config([
            'innovations.feature_name' => 'Etalase Inovasi Kardinah',
            'innovations.public_title' => 'Etalase Inovasi Resmi RSUD Kardinah',
            'innovations.menu_icon' => '🚀',
            'innovations.api_require_key' => false,
        ]);

        $admin = $this->makeAdmin();
        $delegated = User::delegatableMenus();
        $this->assertSame('Etalase Inovasi Kardinah', $delegated['innovations_manage']['label']);
        $this->assertSame('🚀', $delegated['innovations_manage']['icon']);

        $this->actingAs($admin)
            ->get(route('admin.innovations.index'))
            ->assertOk()
            ->assertSee('Manajemen Etalase Inovasi Kardinah');

        $this->get(route('innovations.public.index'))
            ->assertOk()
            ->assertSee('Etalase Inovasi Resmi RSUD Kardinah');

        $this->getJson('/api/v1/innovations')
            ->assertOk()
            ->assertJsonPath('meta.feature_name', 'Etalase Inovasi Kardinah');

        $this->getJson(route('api.openapi.json'))
            ->assertOk()
            ->assertJsonFragment(['name' => 'Etalase Inovasi Kardinah']);
    }

    public function test_single_column_iso8601_partial_launch_date_validation_display_and_year_filter(): void
    {
        $admin = $this->makeAdmin();

        // 1. Valid: YYYY-MM-DD, YYYY-MM, YYYY, dan NULL
        $this->actingAs($admin)->post(route('admin.innovations.store'), [
            'title' => 'Inovasi Tanggal Lengkap',
            'operational_status' => 'aktif',
            'launch_date' => '2026-04-30',
            'is_published' => 1,
        ])->assertRedirect();

        $this->actingAs($admin)->post(route('admin.innovations.store'), [
            'title' => 'Inovasi Bulan Tahun',
            'operational_status' => 'aktif',
            'launch_date' => '2026-08',
            'is_published' => 1,
        ])->assertRedirect();

        $this->actingAs($admin)->post(route('admin.innovations.store'), [
            'title' => 'Inovasi Tahun Saja',
            'operational_status' => 'aktif',
            'launch_date' => '2026',
            'is_published' => 1,
        ])->assertRedirect();

        $this->actingAs($admin)->post(route('admin.innovations.store'), [
            'title' => 'Inovasi Tanpa Tanggal',
            'operational_status' => 'aktif',
            'launch_date' => '',
            'is_published' => 1,
        ])->assertRedirect();

        $full = Innovation::where('title', 'Inovasi Tanggal Lengkap')->firstOrFail();
        $month = Innovation::where('title', 'Inovasi Bulan Tahun')->firstOrFail();
        $year = Innovation::where('title', 'Inovasi Tahun Saja')->firstOrFail();
        $empty = Innovation::where('title', 'Inovasi Tanpa Tanggal')->firstOrFail();

        $this->assertSame('2026-04-30', $full->launch_date);
        $this->assertSame(2026, $full->launch_year);
        $this->assertSame('day', $full->launch_precision);
        $this->assertSame('30 April 2026', $full->launch_date_display);

        $this->assertSame('2026-08', $month->launch_date);
        $this->assertSame(2026, $month->launch_year);
        $this->assertSame('month', $month->launch_precision);
        $this->assertSame('Agustus 2026', $month->launch_date_display);

        $this->assertSame('2026', $year->launch_date);
        $this->assertSame(2026, $year->launch_year);
        $this->assertSame('year', $year->launch_precision);
        $this->assertSame('2026', $year->launch_date_display);

        $this->assertNull($empty->launch_date);
        $this->assertNull($empty->launch_year);
        $this->assertSame('none', $empty->launch_precision);
        $this->assertSame('-', $empty->launch_date_display);

        // 2. Filter tahun (LIKE '2026%') mencakup seluruh presisi di tahun 2026
        $this->assertSame(3, Innovation::byLaunchYear(2026)->count());

        // 3. Tolak tanggal kalender invalid (mis. 30 Februari, bulan 13, teks ngawur)
        foreach (['2025-02-30', '2026-13-01', '26', 'bukan-tanggal'] as $badDate) {
            $this->actingAs($admin)->post(route('admin.innovations.store'), [
                'title' => 'Inovasi Invalid ' . $badDate,
                'operational_status' => 'aktif',
                'launch_date' => $badDate,
            ])->assertSessionHasErrors('launch_date');
        }
    }

    public function test_multi_pdf_many_to_many_sharing_across_collaborations_and_media_cleanup(): void
    {
        Storage::fake('public');
        Storage::fake('local');

        $admin = $this->makeAdmin();

        $logo = UploadedFile::fake()->create('sigita-logo.png', 100, 'image/png');
        $banner = UploadedFile::fake()->create('sigita-banner.jpg', 200, 'image/jpeg');
        $gallery1 = UploadedFile::fake()->create('screen-1.png', 150, 'image/png');

        $pdfBpjs = UploadedFile::fake()->create('pks-bpjs-2026.pdf', 300, 'application/pdf');
        $pdfAddendum = UploadedFile::fake()->create('addendum-bpjs-2026.pdf', 180, 'application/pdf');

        // 1 PDF (new_bpjs) dipakai bersama oleh 3 integrasi BPJS sekaligus, dan 1 integrasi memakai 2 PDF sekaligus!
        $response = $this->actingAs($admin)->post(route('admin.innovations.store'), [
            'title' => 'SIGITA SEHATI Test',
            'short_name' => 'SIGITA',
            'innovation_type' => 'Aplikasi',
            'operational_status' => 'aktif',
            'launch_date' => '2026-04-30',
            'pic_name' => 'PDE',
            'logo' => $logo,
            'banner' => $banner,
            'new_gallery' => [
                [
                    'file' => $gallery1,
                    'media_role' => 'screenshot',
                    'caption' => 'Tampilan Dashboard SIGITA',
                    'is_public' => 1,
                ],
            ],
            'new_documents' => [
                [
                    'temp_key' => 'new_bpjs',
                    'file' => $pdfBpjs,
                    'title' => 'PKS Induk BPJS Kesehatan',
                    'document_number' => 'PKS/001/2026',
                    'is_public' => 0, // Privat default
                ],
                [
                    'temp_key' => 'new_addendum',
                    'file' => $pdfAddendum,
                    'title' => 'Addendum Bridging VClaim & MJKN',
                    'document_number' => 'ADD/002/2026',
                    'is_public' => 1, // Publik
                ],
            ],
            'collaborations_synced' => 1,
            'collaborations' => [
                [
                    'collaboration_type' => 'integrasi',
                    'title' => 'Integrasi VClaim BPJS',
                    'partner_name' => 'BPJS Kesehatan',
                    'new_document_indices' => ['new_bpjs', 'new_addendum'],
                ],
                [
                    'collaboration_type' => 'integrasi',
                    'title' => 'Integrasi Applicare BPJS',
                    'partner_name' => 'BPJS Kesehatan',
                    'new_document_indices' => ['new_bpjs'],
                ],
                [
                    'collaboration_type' => 'integrasi',
                    'title' => 'Integrasi Mobile JKN BPJS',
                    'partner_name' => 'BPJS Kesehatan',
                    'new_document_indices' => ['new_bpjs', 'new_addendum'],
                ],
            ],
        ]);

        $innovation = Innovation::where('title', 'SIGITA SEHATI Test')->firstOrFail();
        $response->assertRedirect(route('admin.innovations.show', $innovation));

        // Pastikan gambar ada di disk public dan PDF ada di disk local (privat)
        Storage::disk('public')->assertExists($innovation->logo_path);
        Storage::disk('public')->assertExists($innovation->banner_path);
        $this->assertCount(1, $innovation->media);
        Storage::disk('public')->assertExists($innovation->media->first()->file_path);

        // Pastikan hanya 2 berkas PDF tersimpan (ZERO duplikasi meskipun ditautkan 5 kali di pivot!)
        $this->assertCount(2, $innovation->documents);
        $docInduk = $innovation->documents()->where('title', 'PKS Induk BPJS Kesehatan')->firstOrFail();
        $docAddendum = $innovation->documents()->where('title', 'Addendum Bridging VClaim & MJKN')->firstOrFail();

        Storage::disk('local')->assertExists($docInduk->file_path);
        Storage::disk('local')->assertExists($docAddendum->file_path);

        // Verifikasi kardinalitas M:N dari kedua sisi
        $this->assertSame(3, $docInduk->collaborations()->count());
        $this->assertSame(2, $docAddendum->collaborations()->count());

        $vclaim = $innovation->collaborations()->where('title', 'Integrasi VClaim BPJS')->firstOrFail();
        $applicare = $innovation->collaborations()->where('title', 'Integrasi Applicare BPJS')->firstOrFail();
        $this->assertSame(2, $vclaim->documents()->count());
        $this->assertSame(1, $applicare->documents()->count());

        // Verifikasi penghapusan inovasi turut membersihkan seluruh file di kedua disk
        $logoPath = $innovation->logo_path;
        $bannerPath = $innovation->banner_path;
        $galleryPath = $innovation->media->first()->file_path;
        $pdfPath1 = $docInduk->file_path;
        $pdfPath2 = $docAddendum->file_path;

        $this->actingAs($admin)
            ->delete(route('admin.innovations.destroy', $innovation))
            ->assertRedirect(route('admin.innovations.index'));

        $this->assertDatabaseMissing('innovations', ['id' => $innovation->id]);
        Storage::disk('public')->assertMissing($logoPath);
        Storage::disk('public')->assertMissing($bannerPath);
        Storage::disk('public')->assertMissing($galleryPath);
        Storage::disk('local')->assertMissing($pdfPath1);
        Storage::disk('local')->assertMissing($pdfPath2);
    }

    public function test_strict_publication_gate_and_privacy_defaults_for_public_catalog_and_rest_api(): void
    {
        Storage::fake('local');
        config(['innovations.api_require_key' => true]);

        $admin = $this->makeAdmin();
        $apiAuth = ApiClient::createWithToken('Website Publik RSUD');
        $headers = ['Authorization' => 'Bearer ' . $apiAuth['plain_token']];

        $privatePdf = UploadedFile::fake()->create('pks-rahasia.pdf', 120, 'application/pdf');
        $publicPdf = UploadedFile::fake()->create('brosur-publik.pdf', 120, 'application/pdf');

        // Simpan inovasi sebagai DRAFT (is_published = false, show_issues_publicly = false)
        $this->actingAs($admin)->post(route('admin.innovations.store'), [
            'title' => 'Inovasi Rahasia Draft',
            'slug' => 'inovasi-rahasia-draft',
            'innovation_type' => 'Aplikasi',
            'operational_status' => 'aktif',
            'description' => 'Deskripsi lengkap inovasi.',
            'issues' => 'Kendala internal sensitif tidak boleh bocor.',
            'is_published' => 0,
            'show_issues_publicly' => 0,
            'new_documents' => [
                [
                    'temp_key' => 'doc_priv',
                    'file' => $privatePdf,
                    'title' => 'PKS Internal Privat',
                    'is_public' => 0,
                ],
                [
                    'temp_key' => 'doc_pub',
                    'file' => $publicPdf,
                    'title' => 'Ringkasan Kerjasama Publik',
                    'is_public' => 1,
                ],
            ],
            'collaborations_synced' => 1,
            'collaborations' => [
                [
                    'collaboration_type' => 'kerjasama',
                    'title' => 'Kerjasama Bank Jateng',
                    'partner_name' => 'Bank Jateng',
                    'new_document_indices' => ['doc_priv', 'doc_pub'],
                ],
            ],
        ])->assertRedirect();

        $innovation = Innovation::where('slug', 'inovasi-rahasia-draft')->firstOrFail();
        $privDoc = $innovation->documents()->where('title', 'PKS Internal Privat')->firstOrFail();
        $pubDoc = $innovation->documents()->where('title', 'Ringkasan Kerjasama Publik')->firstOrFail();

        // 1. Tanpa API Key saat api_require_key=true -> 401
        $this->getJson('/api/v1/innovations')->assertUnauthorized();

        // 2. Saat masih DRAFT: tidak muncul di katalog publik, 404 pada detail & PDF publik, tidak muncul di REST API
        $this->get(route('innovations.public.index'))
            ->assertOk()
            ->assertDontSee('Inovasi Rahasia Draft');

        $this->get(route('innovations.public.show', $innovation->slug))->assertNotFound();
        $this->get(route('innovations.public.documents.download', [$innovation->slug, $pubDoc]))->assertNotFound();
        $this->get(route('innovations.public.documents.download', [$innovation->slug, $privDoc]))->assertNotFound();

        $this->withHeaders($headers)
            ->getJson('/api/v1/innovations')
            ->assertOk()
            ->assertJsonPath('meta.total_records', 0);

        $this->withHeaders($headers)
            ->getJson('/api/v1/innovations/' . $innovation->slug)
            ->assertNotFound();

        // Internal admin tetap bisa mengunduh PDF privat maupun publik
        $this->actingAs($admin)
            ->get(route('admin.innovations.documents.download', [$innovation, $privDoc]))
            ->assertOk();

        // 3. Publikasikan inovasi via toggle-publish
        $this->actingAs($admin)
            ->post(route('admin.innovations.toggle-publish', $innovation))
            ->assertRedirect();

        $this->assertTrue($innovation->fresh()->is_published);

        // Sekarang muncul di katalog publik, TETAPI issues tetap tersembunyi & PDF privat tetap 404
        $this->get(route('innovations.public.index'))
            ->assertOk()
            ->assertSee('Inovasi Rahasia Draft');

        $this->get(route('innovations.public.show', $innovation->slug))
            ->assertOk()
            ->assertSee('Inovasi Rahasia Draft')
            ->assertSee('Ringkasan Kerjasama Publik')
            ->assertDontSee('Kendala internal sensitif tidak boleh bocor.')
            ->assertDontSee('PKS Internal Privat');

        // PDF publik bisa diunduh (200), PDF privat tetap 404!
        $this->get(route('innovations.public.documents.download', [$innovation->slug, $pubDoc]))
            ->assertOk();
        $this->get(route('innovations.public.documents.download', [$innovation->slug, $privDoc]))
            ->assertNotFound();

        // REST API: issues = null, hanya 1 PDF publik pada collaborations[0].documents & documents
        $this->withHeaders($headers)
            ->getJson('/api/v1/innovations/' . $innovation->slug)
            ->assertOk()
            ->assertJsonPath('data.slug', 'inovasi-rahasia-draft')
            ->assertJsonPath('data.issues', null)
            ->assertJsonCount(1, 'data.documents')
            ->assertJsonPath('data.documents.0.title', 'Ringkasan Kerjasama Publik')
            ->assertJsonCount(1, 'data.collaborations.0.documents');

        // 4. Aktifkan show_issues_publicly -> issues tampil di publik & API
        $innovation->update(['show_issues_publicly' => true]);

        $this->get(route('innovations.public.show', $innovation->slug))
            ->assertOk()
            ->assertSee('Kendala internal sensitif tidak boleh bocor.');

        $this->withHeaders($headers)
            ->getJson('/api/v1/innovations/' . $innovation->slug)
            ->assertOk()
            ->assertJsonPath('data.issues', 'Kendala internal sensitif tidak boleh bocor.');

        // 5. Mode api_require_key = false -> bisa diakses tanpa API Key
        config(['innovations.api_require_key' => false]);
        $this->getJson('/api/v1/innovations')
            ->assertOk()
            ->assertJsonPath('meta.total_records', 1);
    }

    public function test_initial_excel_seeder_imports_22_draft_innovations_idempotently_and_csv_export_works(): void
    {
        $this->seed(InnovationInitialSeeder::class);

        $this->assertSame(22, Innovation::count());
        $this->assertSame(0, Innovation::published()->count());

        $sigita = Innovation::where('slug', 'sigita-sehati')->firstOrFail();
        $this->assertSame('2026-04-30', $sigita->launch_date);
        $this->assertSame('30 April 2026', $sigita->launch_date_display);
        $this->assertSame(7, $sigita->collaborations()->count());

        $sipakar = Innovation::where('slug', 'sipakar')->firstOrFail();
        $this->assertSame('Aplikasi', $sipakar->innovation_type);
        $this->assertSame('2026-08-29', $sipakar->launch_date);

        $lekontangi = Innovation::where('slug', 'lekontangi')->firstOrFail();
        $this->assertSame('manual', $lekontangi->operational_status);
        $this->assertStringContainsString('telepon duty manager', (string) $lekontangi->notes);

        $tombo = Innovation::where('slug', 'tombo-teko-loro-lungo')->firstOrFail();
        $this->assertSame('2022', $tombo->launch_date);
        $this->assertSame('2022', $tombo->launch_date_display);
        $this->assertSame(1, $tombo->collaborations()->count());

        $mba = Innovation::where('slug', 'mba-nonai-anteng')->firstOrFail();
        $this->assertSame('2026', $mba->launch_date);
        $this->assertSame(2, $mba->collaborations()->count());

        // Jalankan seeder kedua kali -> harus idempoten (tetap 22 inovasi & 7 kerjasama SIGITA)
        $this->seed(InnovationInitialSeeder::class);
        $this->assertSame(22, Innovation::count());
        $this->assertSame(7, $sigita->collaborations()->count());

        // Ekspor CSV oleh admin berhasil
        $admin = $this->makeAdmin();
        $csvResponse = $this->actingAs($admin)->get(route('admin.innovations.export-csv'));
        $csvResponse->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csvResponse->headers->get('Content-Type'));
        $csvContent = $csvResponse->streamedContent();
        $this->assertStringContainsString('SIGITA SEHATI', $csvContent);
        $this->assertStringContainsString('LEKONTANGI', $csvContent);
    }

    public function test_update_flow_supports_reusing_existing_pdf_adding_new_pdf_deleting_pdf_and_prevents_idor(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $admin = $this->makeAdmin();

        // Buat inovasi lain dengan dokumen PDF miliknya sendiri (uji anti-IDOR)
        $otherInnovation = Innovation::create([
            'slug' => 'inovasi-lain',
            'title' => 'Inovasi Lain',
            'operational_status' => 'aktif',
        ]);
        $otherDoc = InnovationDocument::create([
            'innovation_id' => $otherInnovation->id,
            'title' => 'PDF Milik Inovasi Lain',
            'file_path' => 'innovations/' . $otherInnovation->id . '/documents/other.pdf',
            'original_filename' => 'other.pdf',
            'file_size' => 100,
            'mime_type' => 'application/pdf',
            'is_public' => false,
        ]);

        // Buat inovasi target dengan 2 PDF awal
        $pdf1 = UploadedFile::fake()->create('pks-jateng.pdf', 150, 'application/pdf');
        $pdf2 = UploadedFile::fake()->create('lampiran-lama.pdf', 100, 'application/pdf');

        $this->actingAs($admin)->post(route('admin.innovations.store'), [
            'title' => 'MBA NONAI ANTENG',
            'slug' => 'mba-nonai-anteng',
            'operational_status' => 'aktif',
            'launch_date' => '2026',
            'new_documents' => [
                ['temp_key' => 'pks', 'file' => $pdf1, 'title' => 'PKS Bank Jateng', 'is_public' => 0],
                ['temp_key' => 'lama', 'file' => $pdf2, 'title' => 'Lampiran Lama', 'is_public' => 0],
            ],
            'collaborations_synced' => 1,
            'collaborations' => [
                [
                    'collaboration_type' => 'integrasi',
                    'title' => 'Host to Host Bank Jateng',
                    'partner_name' => 'Bank Jateng',
                    'new_document_indices' => ['pks', 'lama'],
                ],
            ],
        ])->assertRedirect();

        $innovation = Innovation::where('slug', 'mba-nonai-anteng')->firstOrFail();
        $docPks = $innovation->documents()->where('title', 'PKS Bank Jateng')->firstOrFail();
        $docLama = $innovation->documents()->where('title', 'Lampiran Lama')->firstOrFail();
        $collabH2h = $innovation->collaborations()->firstOrFail();
        $oldLamaPath = $docLama->file_path;

        // Pastikan halaman edit dapat dibuka dengan lancar
        $this->actingAs($admin)
            ->get(route('admin.innovations.edit', $innovation))
            ->assertOk()
            ->assertSee('PKS Bank Jateng')
            ->assertSee('Host to Host Bank Jateng');

        // Update: hapus docLama, tambah PDF baru (pdfQris), tautkan docPks yang sama ke 2 kerjasama (H2H & QRIS baru),
        // dan coba sisipkan IDOR ($otherDoc->id) yang harus diabaikan!
        $pdfQris = UploadedFile::fake()->create('lampiran-qris.pdf', 120, 'application/pdf');

        $this->actingAs($admin)->put(route('admin.innovations.update', $innovation), [
            'title' => 'MBA NONAI ANTENG Updated',
            'slug' => 'mba-nonai-anteng',
            'operational_status' => 'aktif',
            'launch_date' => '2026-05',
            'existing_documents' => [
                $docPks->id => [
                    'title' => 'PKS Induk Bank Jateng (Revisi)',
                    'is_public' => 1,
                ],
                $docLama->id => [
                    '_delete' => 1,
                ],
            ],
            'new_documents' => [
                [
                    'temp_key' => 'qris_doc',
                    'file' => $pdfQris,
                    'title' => 'Dokumen Teknis QRIS',
                    'is_public' => 0,
                ],
            ],
            'collaborations_synced' => 1,
            'collaborations' => [
                [
                    'id' => $collabH2h->id,
                    'collaboration_type' => 'integrasi',
                    'title' => 'Host to Host Bank Jateng',
                    'partner_name' => 'Bank Jateng',
                    'document_ids' => [$docPks->id, $otherDoc->id], // $otherDoc->id harus ditolak (anti-IDOR)
                ],
                [
                    'collaboration_type' => 'integrasi',
                    'title' => 'Pembayaran QRIS Bank Jateng',
                    'partner_name' => 'Bank Jateng',
                    'document_ids' => [$docPks->id],
                    'new_document_indices' => ['qris_doc'],
                ],
            ],
        ])->assertRedirect(route('admin.innovations.show', $innovation));

        $innovation->refresh();
        $this->assertSame('2026-05', $innovation->launch_date);
        $this->assertSame('Mei 2026', $innovation->launch_date_display);

        // docLama terhapus dari DB & storage
        $this->assertDatabaseMissing('innovation_documents', ['id' => $docLama->id]);
        Storage::disk('local')->assertMissing($oldLamaPath);

        // docPks diperbarui & dipakai bersama oleh 2 item kerjasama
        $docPks->refresh();
        $this->assertSame('PKS Induk Bank Jateng (Revisi)', $docPks->title);
        $this->assertTrue($docPks->is_public);
        $this->assertSame(2, $docPks->collaborations()->count());

        // Anti-IDOR: $otherDoc TIDAK tertaut ke $collabH2h
        $collabH2h->refresh();
        $this->assertSame([$docPks->id], $collabH2h->documents()->pluck('innovation_documents.id')->all());

        // Item kerjasama QRIS baru memiliki 2 PDF (docPks eksisting + pdfQris baru)
        $collabQris = $innovation->collaborations()->where('title', 'Pembayaran QRIS Bank Jateng')->firstOrFail();
        $this->assertSame(2, $collabQris->documents()->count());
    }
}
