<?php

namespace Tests\Feature\RiskManagement;

use App\Models\RiskItem;
use App\Models\RiskJob;
use App\Models\RiskStage;
use App\Models\RiskWorksheet;
use App\Models\SubUnit;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RiskAccessControlTest extends TestCase
{
    use RefreshDatabase;

    protected Unit $unitA;
    protected Unit $unitB;
    protected SubUnit $subUnitA1;
    protected SubUnit $subUnitA2;
    protected SubUnit $subUnitB1;

    protected User $admin;
    protected User $supervisorA;
    protected User $operatorRiskWriter;
    protected User $operatorNonRisk;
    protected User $operatorSubUnitA2;
    protected User $delegatedMonitor;

    protected RiskWorksheet $worksheetA1;
    protected RiskWorksheet $worksheetA2;
    protected RiskWorksheet $worksheetB1;
    protected RiskItem $riskA1;

    protected function setUp(): void
    {
        parent::setUp();

        $this->unitA = Unit::create(['code' => 'UA', 'name' => 'Unit Pelayanan', 'is_active' => true]);
        $this->unitB = Unit::create(['code' => 'UB', 'name' => 'Unit Penunjang', 'is_active' => true]);

        $this->subUnitA1 = SubUnit::create(['unit_id' => $this->unitA->id, 'code' => 'A1', 'name' => 'Poli Umum', 'is_active' => true]);
        $this->subUnitA2 = SubUnit::create(['unit_id' => $this->unitA->id, 'code' => 'A2', 'name' => 'Poli Anak', 'is_active' => true]);
        $this->subUnitB1 = SubUnit::create(['unit_id' => $this->unitB->id, 'code' => 'B1', 'name' => 'Instalasi Farmasi', 'is_active' => true]);

        $this->admin = User::factory()->create(['role' => 'Administrator', 'is_active' => true]);
        $this->supervisorA = User::factory()->create(['role' => 'Supervisor', 'unit_id' => $this->unitA->id, 'is_active' => true]);

        $this->operatorRiskWriter = User::factory()->create([
            'role' => 'Operator',
            'unit_id' => $this->unitA->id,
            'sub_unit_id' => $this->subUnitA1->id,
            'can_propose' => false,
            'can_manage_risk' => true,
            'is_active' => true,
        ]);

        // Punya izin RBA (can_propose=true), tapi TIDAK punya izin Manajemen Risiko (can_manage_risk=false)
        $this->operatorNonRisk = User::factory()->create([
            'role' => 'Operator',
            'unit_id' => $this->unitA->id,
            'sub_unit_id' => $this->subUnitA1->id,
            'can_propose' => true,
            'can_manage_risk' => false,
            'is_active' => true,
        ]);

        $this->operatorSubUnitA2 = User::factory()->create([
            'role' => 'Operator',
            'unit_id' => $this->unitA->id,
            'sub_unit_id' => $this->subUnitA2->id,
            'can_manage_risk' => true,
            'is_active' => true,
        ]);

        $this->delegatedMonitor = User::factory()->create([
            'role' => 'Operator',
            'unit_id' => $this->unitB->id,
            'sub_unit_id' => $this->subUnitB1->id,
            'can_manage_risk' => false,
            'menu_permissions' => ['risk_management_monitor'],
            'is_active' => true,
        ]);

        $this->worksheetA1 = RiskWorksheet::create([
            'unit_id' => $this->unitA->id,
            'sub_unit_id' => $this->subUnitA1->id,
            'year' => 2026,
            'title' => 'Kertas Kerja Poli Umum 2026',
            'created_by' => $this->operatorRiskWriter->id,
        ]);

        $job = RiskJob::create([
            'risk_worksheet_id' => $this->worksheetA1->id,
            'order' => 1,
            'name' => 'Pendaftaran Pasien',
        ]);
        $stage = RiskStage::create([
            'risk_job_id' => $job->id,
            'order' => 1,
            'name' => 'Verifikasi BPJS',
        ]);
        $this->riskA1 = RiskItem::create([
            'risk_stage_id' => $stage->id,
            'order' => 1,
            'risk_statement' => 'Antrean menumpuk akibat bridging lambat',
            'is_controllable' => false,
        ]);

        $this->worksheetA2 = RiskWorksheet::create([
            'unit_id' => $this->unitA->id,
            'sub_unit_id' => $this->subUnitA2->id,
            'year' => 2026,
            'title' => 'Kertas Kerja Poli Anak 2026',
        ]);

        $this->worksheetB1 = RiskWorksheet::create([
            'unit_id' => $this->unitB->id,
            'sub_unit_id' => $this->subUnitB1->id,
            'year' => 2026,
            'title' => 'Kertas Kerja Farmasi 2026',
        ]);
    }

    public function test_only_operator_with_can_manage_risk_can_mutate_own_sub_unit(): void
    {
        // 1. Operator tanpa izin risiko tidak boleh membuat/mengubah meskipun can_propose = true
        $this->actingAs($this->operatorNonRisk)
            ->get(route('risk-management.worksheets.show', $this->worksheetA1))
            ->assertOk()
            ->assertSee('mode baca-saja');

        $this->actingAs($this->operatorNonRisk)
            ->post(route('risk-management.worksheets.store'), ['year' => 2027])
            ->assertStatus(403);

        $this->actingAs($this->operatorNonRisk)
            ->post(route('risk-management.jobs.store', $this->worksheetA1), ['name' => 'Pekerjaan Ilegal'])
            ->assertStatus(403);

        $this->actingAs($this->operatorNonRisk)
            ->put(route('risk-management.risks.analysis.sync', $this->riskA1), ['causes' => []])
            ->assertStatus(403);

        // 2. Operator berizin khusus (can_manage_risk=true, can_propose=false) BISA membuat & menginput untuk sub-unitnya
        $this->actingAs($this->operatorRiskWriter)
            ->post(route('risk-management.worksheets.store'), [
                'year' => 2027,
                'title' => 'Kertas Kerja Poli Umum 2027',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertDatabaseHas('risk_worksheets', [
            'sub_unit_id' => $this->subUnitA1->id,
            'year' => 2027,
        ]);

        // 3. Operator berizin dari Sub Unit lain (A2) DILARANG melihat atau mengedit Sub Unit A1
        $this->actingAs($this->operatorSubUnitA2)
            ->get(route('risk-management.worksheets.show', $this->worksheetA1))
            ->assertStatus(403);

        $this->actingAs($this->operatorSubUnitA2)
            ->post(route('risk-management.jobs.store', $this->worksheetA1), ['name' => 'Lintas Sub Unit'])
            ->assertStatus(403);
    }

    public function test_supervisor_and_delegated_monitor_have_read_only_access_within_scope(): void
    {
        // Supervisor Unit A dapat melihat A1 & A2, ditolak pada Unit B, serta read-only
        $this->actingAs($this->supervisorA)
            ->get(route('risk-management.worksheets.show', $this->worksheetA1))
            ->assertOk();

        $this->actingAs($this->supervisorA)
            ->get(route('risk-management.worksheets.show', $this->worksheetA2))
            ->assertOk();

        $this->actingAs($this->supervisorA)
            ->get(route('risk-management.worksheets.show', $this->worksheetB1))
            ->assertStatus(403);

        $this->actingAs($this->supervisorA)
            ->post(route('risk-management.jobs.store', $this->worksheetA1), ['name' => 'Supervisor Mutate'])
            ->assertStatus(403);

        // Delegated monitor lintas unit dapat melihat seluruh unit secara read-only
        $this->actingAs($this->delegatedMonitor)
            ->get(route('risk-management.worksheets.show', $this->worksheetA1))
            ->assertOk();

        $this->actingAs($this->delegatedMonitor)
            ->post(route('risk-management.jobs.store', $this->worksheetA1), ['name' => 'Monitor Mutate'])
            ->assertStatus(403);
    }

    public function test_admin_can_grant_and_revoke_can_manage_risk_permission_on_users(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.users.store'), [
                'name' => 'Operator Baru',
                'email' => 'opbaru@example.com',
                'password' => 'Password123!',
                'password_confirmation' => 'Password123!',
                'role' => 'Operator',
                'unit_id' => $this->unitA->id,
                'sub_unit_id' => $this->subUnitA1->id,
                'can_propose' => '1',
                // can_manage_risk tidak dicentang -> default false
            ])
            ->assertRedirect(route('admin.users.index'));

        $created = User::where('email', 'opbaru@example.com')->firstOrFail();
        $this->assertFalse($created->can_manage_risk);
        $this->assertFalse($created->canManageRisk());

        $this->actingAs($this->admin)
            ->put(route('admin.users.update', $created), [
                'name' => 'Operator Baru',
                'email' => 'opbaru@example.com',
                'role' => 'Operator',
                'unit_id' => $this->unitA->id,
                'sub_unit_id' => $this->subUnitA1->id,
                'can_propose' => '1',
                'can_manage_risk' => '1',
                'is_active' => '1',
            ])
            ->assertRedirect(route('admin.users.index'));

        $this->assertTrue($created->fresh()->can_manage_risk);
        $this->assertTrue($created->fresh()->canManageRisk());
    }
}
