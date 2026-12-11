<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\GpsTrack;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Support\Roles;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AccountDeletionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(RolesSeeder::class);
        config(['starlite.delete_password' => 'sandi-uji-hapus']);
    }

    public function test_deleting_an_account_needs_the_delete_password(): void
    {
        $budi = $this->salesWithData('budi', 'absensi/budi');
        $admin = User::factory()->role(Roles::ADMIN)->create();

        $this->actingAs($admin)->delete("/users/{$budi->id}")->assertSessionHas('error', 'Password salah. Akun '.$budi->name.' tidak dihapus.');
        $this->actingAs($admin)->delete("/users/{$budi->id}", ['delete_password' => 'salah'])->assertSessionHas('error');
        $this->assertModelExists($budi);
        $this->assertSame(1, Attendance::query()->count());

        // Password belum diatur di .env: hapus akun ditolak, bukan dibuka untuk semua.
        config(['starlite.delete_password' => null]);
        $this->actingAs($admin)->delete("/users/{$budi->id}", ['delete_password' => ''])->assertSessionHas('error', 'Password hapus akun belum diatur. Isi ACCOUNT_DELETE_PASSWORD di .env.');
        $this->assertModelExists($budi);
    }

    public function test_deleting_account_removes_its_data_and_photos_only(): void
    {
        $budi = $this->salesWithData('budi', 'absensi/budi');
        $this->salesWithData('rina', 'absensi/rina');
        // Foto dari username lama dan file tanpa baris absensi di folder yang sama.
        Storage::disk('local')->put('absensi/budi/2026-11-30/sisa.jpg', 'jpg');
        $admin = User::factory()->role(Roles::ADMIN)->create();

        $this->actingAs($admin)->delete("/users/{$budi->id}", ['delete_password' => 'sandi-uji-hapus'])->assertRedirect('/users');

        $this->assertModelMissing($budi);
        $this->assertSame(['rina'], Attendance::query()->pluck('username')->all());
        $this->assertSame(['rina'], GpsTrack::query()->pluck('username')->all());
        $this->assertSame(['rina'], LeaveRequest::query()->pluck('username')->all());
        $this->assertSame(['absensi/rina/2026-12-01/CLOCK_IN.jpg'], Storage::disk('local')->allFiles('absensi'));
    }

    public function test_photo_folder_shared_with_another_account_is_kept(): void
    {
        $first = $this->salesWithData('a b', 'absensi/a_b', 'first');
        $this->salesWithData('a_b', 'absensi/a_b', 'second');
        $admin = User::factory()->role(Roles::ADMIN)->create();

        $this->actingAs($admin)->delete("/users/{$first->id}", ['delete_password' => 'sandi-uji-hapus']);

        Storage::disk('local')->assertMissing('absensi/a_b/2026-12-01/first.jpg');
        Storage::disk('local')->assertExists('absensi/a_b/2026-12-01/second.jpg');
    }

    private function salesWithData(string $username, string $folder, string $file = 'CLOCK_IN'): User
    {
        $user = User::factory()->role(Roles::SALES)->create(['username' => $username]);
        $path = "{$folder}/2026-12-01/{$file}.jpg";
        Storage::disk('local')->put($path, 'jpg');

        Attendance::query()->create([
            'legacy_id' => "ABS-{$username}", 'user_id' => $user->id, 'tanggal' => '2026-12-01', 'username' => $username, 'foto_in' => $path,
        ]);
        GpsTrack::query()->create(['attendance_legacy_id' => "ABS-{$username}", 'username' => $username]);
        LeaveRequest::query()->create([
            'legacy_id' => "IZN-{$username}", 'username' => $username, 'tanggal_izin' => ['2026-12-02'], 'jumlah_hari' => 1, 'status' => 'Pending',
        ]);

        return $user;
    }
}
