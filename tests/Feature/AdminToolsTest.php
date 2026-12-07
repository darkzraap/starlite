<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\GpsTrack;
use App\Models\Setting;
use App\Models\User;
use App\Support\Roles;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminToolsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $budi;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        CarbonImmutable::setTestNow('2026-12-07 12:00:00');
        Setting::put(Setting::MAX_CLOCK_IN, '09:00');
        $this->admin = User::factory()->role(Roles::ADMIN)->create(['name' => 'Ani']);
        $this->budi = User::factory()->role(Roles::SALES)->create(['username' => 'budi', 'name' => 'Budi', 'pic' => 'Arya / David', 'stasiun' => 'Stasiun Bandung', 'provinsi' => 'Jawa Barat']);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function manual(array $data)
    {
        return $this->actingAs($this->admin)->post('/attendance/manual', $data + [
            'user_id' => $this->budi->id, 'tanggal' => '2026-12-05', 'alasan' => 'HP rusak',
        ]);
    }

    public function test_manual_clock_in_then_out(): void
    {
        $this->manual(['type' => 'IN', 'jam' => '09:30', 'target_visit' => 6, 'target_closing_hc' => 3])->assertSessionHas('status');
        $in = Attendance::query()->sole();
        $this->assertSame('Late', $in->status_in);
        $this->assertSame('ABS-20261205093000M', $in->legacy_id);
        $this->assertStringStartsWith('MANUAL oleh Admin Ani', $in->koordinat_in);
        $this->assertSame('Stasiun Bandung', $in->stasiun_in);

        GpsTrack::query()->create(['attendance_legacy_id' => $in->legacy_id, 'username' => 'budi', 'tanggal' => '2026-12-05', 'status_koneksi' => 'CONNECTED']);

        $this->manual(['type' => 'OUT', 'jam' => '18:15', 'aktual_wo' => 2, 'aktual_hc' => 1, 'pending_wo' => 0, 'cid' => "C-1, C-2\nC-3"])->assertSessionHas('status');
        $out = $in->fresh();
        $this->assertSame('18:15:00', $out->jam_out);
        $this->assertSame('Completed', $out->status_out);
        $this->assertSame('C-1, C-2, C-3', $out->cid_list);
        $this->assertSame(1, $out->aktual_hc);
        $this->assertSame('COMPLETED', GpsTrack::query()->sole()->status_koneksi);
    }

    public function test_exact_cutoff_minute_is_on_time(): void
    {
        $this->manual(['type' => 'IN', 'jam' => '09:00'])->assertSessionHas('status');

        $this->assertSame('On Time', Attendance::query()->sole()->status_in);
    }

    public function test_manual_rules_are_enforced(): void
    {
        $this->manual(['type' => 'OUT', 'jam' => '18:00'])->assertSessionHas('error');          // belum clock-in
        $this->manual(['type' => 'IN', 'jam' => '08:00', 'tanggal' => '2026-12-09'])->assertSessionHas('error'); // tanggal belum terjadi
        $this->manual(['type' => 'IN', 'jam' => '08:00'])->assertSessionHas('status');
        $this->manual(['type' => 'IN', 'jam' => '08:30'])->assertSessionHas('error');          // dobel clock-in
        $this->manual(['type' => 'OUT', 'jam' => '07:00'])->assertSessionHas('error');          // sebelum jam masuk
        $this->manual(['type' => 'IN', 'jam' => '08:00', 'alasan' => 'x'])->assertSessionHasErrorsIn('in', 'alasan');
        $this->assertSame(1, Attendance::query()->count());
    }

    public function test_only_admin_can_use_manual_attendance(): void
    {
        $pic = User::factory()->role(Roles::PIC)->create();

        $this->actingAs($pic)->get('/attendance/manual')->assertForbidden();
        $this->actingAs($this->budi)->post('/attendance/manual', [])->assertForbidden();
        $this->actingAs($this->admin)->get('/attendance/manual')->assertOk()->assertSee('Clock-in manual')->assertSee('Budi');
    }

    public function test_generate_pic_accounts_for_missing_pics_only(): void
    {
        User::factory()->role(Roles::SALES)->create(['username' => 'rina', 'pic' => 'Sinta']);
        User::factory()->role(Roles::PIC)->create(['username' => 'pic.arya', 'name' => 'Arya', 'pic' => 'Arya']);

        $response = $this->actingAs($this->admin)->post('/users/akun-pic');

        $created = collect(session('pic_created'));
        $this->assertSame(['David', 'Sinta'], $created->pluck('nama')->sort()->values()->all());
        $david = User::query()->where('username', 'pic.david')->sole();
        $this->assertTrue($david->hasRole(Roles::PIC));
        $this->assertSame('David', $david->picName());
        $this->assertTrue(Hash::check($created->firstWhere('nama', 'David')['password'], $david->password));
        $response->assertSessionHas('status');

        // Dijalankan lagi: semua PIC sudah punya akun.
        $this->actingAs($this->admin)->post('/users/akun-pic')->assertSessionMissing('pic_created');
        $this->assertSame(1, User::query()->where('username', 'like', 'pic.david%')->count());
    }
}
