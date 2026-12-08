<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Support\Roles;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LeaveTest extends TestCase
{
    use RefreshDatabase;

    private User $sales;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        CarbonImmutable::setTestNow('2026-12-07 08:00:00');
        $this->sales = User::factory()->role(Roles::SALES)->create(['username' => 'budi', 'name' => 'Budi', 'pic' => 'Arya / David', 'provinsi' => 'Jawa Barat']);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function submit(array $override = [])
    {
        return $this->actingAs($this->sales)->post('/izin', $override + [
            'jenis' => 'Sakit', 'dari' => '2026-12-09', 'sampai' => '2026-12-11', 'keterangan' => 'Demam dan flu berat',
        ]);
    }

    public function test_sales_submits_a_date_range(): void
    {
        $this->submit()->assertRedirect('/absen')->assertSessionHas('status');

        $leave = LeaveRequest::query()->sole();
        $this->assertSame(['2026-12-09', '2026-12-10', '2026-12-11'], $leave->tanggal_izin);
        $this->assertSame(3, $leave->jumlah_hari);
        $this->assertSame('Pending', $leave->status);
        $this->assertSame('Arya / David', $leave->pic);
        $this->assertStringContainsString('Diajukan oleh Budi', $leave->riwayat);
    }

    public function test_overlapping_dates_and_attended_days_are_rejected(): void
    {
        $this->submit()->assertSessionHas('status');
        $this->submit(['dari' => '2026-12-11', 'sampai' => '2026-12-12'])->assertSessionHas('error');
        $this->assertSame(1, LeaveRequest::query()->count());

        Attendance::query()->create(['legacy_id' => 'A1', 'tanggal' => '2026-12-14', 'username' => 'budi', 'nama_sales' => 'Budi', 'jam_in' => '08:00:00']);
        $this->submit(['dari' => '2026-12-14', 'sampai' => null])->assertSessionHas('error');
        $this->assertSame(1, LeaveRequest::query()->count());
    }

    public function test_date_window_and_missing_pic_are_enforced(): void
    {
        $this->submit(['dari' => '2026-11-20', 'sampai' => null])->assertSessionHas('error');
        $this->submit(['dari' => '2027-04-01', 'sampai' => null])->assertSessionHas('error');
        $this->submit(['dari' => '2026-12-01', 'sampai' => '2027-01-15'])->assertSessionHas('error');
        $this->assertSame(0, LeaveRequest::query()->count());

        $this->sales->update(['pic' => '-']);
        $this->submit()->assertSessionHas('error');
        $this->assertSame(0, LeaveRequest::query()->count());
    }

    public function test_sales_can_cancel_only_own_pending(): void
    {
        $this->submit();
        $leave = LeaveRequest::query()->sole();

        $other = User::factory()->role(Roles::SALES)->create(['pic' => 'Arya']);
        $this->actingAs($other)->delete("/izin/{$leave->id}")->assertSessionHas('error');
        $this->assertSame('Pending', $leave->fresh()->status);

        $this->actingAs($this->sales)->delete("/izin/{$leave->id}")->assertSessionHas('status');
        $this->assertSame('Cancelled', $leave->fresh()->status);
    }

    public function test_pic_decides_only_for_own_team_and_only_once(): void
    {
        $this->submit();
        $leave = LeaveRequest::query()->sole();
        $arya = User::factory()->role(Roles::PIC)->create(['name' => 'Arya', 'pic' => 'Arya']);
        $sinta = User::factory()->role(Roles::PIC)->create(['name' => 'Sinta', 'pic' => 'Sinta']);

        $this->actingAs($sinta)->post("/izin/kelola/{$leave->id}", ['keputusan' => 'Approved'])->assertSessionHas('error');
        $this->assertSame('Pending', $leave->fresh()->status);

        $this->actingAs($arya)->post("/izin/kelola/{$leave->id}", ['keputusan' => 'Approved', 'catatan' => 'Cepat sembuh'])->assertSessionHas('status');
        $leave->refresh();
        $this->assertSame('Approved', $leave->status);
        $this->assertSame('PIC Arya', $leave->diproses_oleh);
        $this->assertSame('Cepat sembuh', $leave->catatan);

        $this->actingAs($arya)->post("/izin/kelola/{$leave->id}", ['keputusan' => 'Rejected'])->assertSessionHas('error');
        $this->assertSame('Approved', $leave->fresh()->status);
    }

    public function test_pic_list_is_scoped_and_admin_can_reset_and_delete(): void
    {
        $this->submit();
        $leave = LeaveRequest::query()->sole();
        $sinta = User::factory()->role(Roles::PIC)->create(['name' => 'Sinta', 'pic' => 'Sinta']);
        $admin = User::factory()->role(Roles::ADMIN)->create(['name' => 'Ani']);

        $this->actingAs($sinta)->get('/izin/kelola')->assertOk()->assertDontSee('Demam dan flu berat');
        $this->actingAs($admin)->get('/izin/kelola')->assertOk()->assertSee('Demam dan flu berat');

        $this->actingAs($admin)->post("/izin/kelola/{$leave->id}", ['keputusan' => 'Rejected']);
        $this->assertSame('Rejected', $leave->fresh()->status);
        $this->actingAs($admin)->post("/izin/kelola/{$leave->id}", ['keputusan' => 'Pending']);
        $leave->refresh();
        $this->assertSame('Pending', $leave->status);
        $this->assertNull($leave->diproses_oleh);

        $this->actingAs($admin)->delete("/izin/kelola/{$leave->id}")->assertSessionHas('status');
        $this->assertSame(0, LeaveRequest::query()->count());
    }

    public function test_view_all_permission_can_view_but_not_decide_and_sales_cannot_manage(): void
    {
        $this->submit();
        $leave = LeaveRequest::query()->sole();
        $manager = User::factory()->create();
        $manager->givePermissionTo('izin.view-all');

        $this->actingAs($manager)->get('/izin/kelola')->assertOk()->assertSee('Demam dan flu berat');
        $this->actingAs($manager)->post("/izin/kelola/{$leave->id}", ['keputusan' => 'Approved'])->assertForbidden();
        $this->actingAs($this->sales)->get('/izin/kelola')->assertForbidden();
        $this->actingAs($manager)->get('/izin')->assertForbidden();
    }
}
