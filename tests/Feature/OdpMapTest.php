<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Odp;
use App\Models\Station;
use App\Models\User;
use App\Support\Roles;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OdpMapTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Station $bandung;

    private Station $cimahi;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        $this->admin = User::factory()->role(Roles::ADMIN)->create();
        $this->bandung = Station::query()->create(['legacy_id' => 'STN-1', 'kota' => 'Bandung', 'nama' => 'Stasiun Bandung']);
        $this->cimahi = Station::query()->create(['legacy_id' => 'STN-2', 'kota' => 'Cimahi', 'nama' => 'Stasiun Cimahi']);

        $this->odp($this->bandung, 'ODP-A', [-6.91, 107.61], ['Terisi', 'Terisi', 'Terisi', 'Kosong']);
        $this->odp($this->bandung, 'ODP-B', null, ['Isolir', 'Kosong']);
        $this->odp($this->cimahi, 'ODP-C', [-6.88, 107.54], ['Dismantle']);
    }

    public function test_only_odps_with_coordinates_become_points_with_port_mix_and_totals(): void
    {
        $response = $this->actingAs($this->admin)->get('/odp-maps')->assertOk();

        $points = $response->viewData('points');
        $this->assertSame(['ODP-A', 'ODP-C'], $points->pluck('kode')->all());
        $this->assertSame(['Terisi' => 3, 'Kosong' => 1, 'Isolir' => 0, 'Dismantle' => 0], $points[0]['ports']);
        // Status per nomor port untuk popup: 0 Terisi, 1 Kosong, 2 Isolir, 3 Dismantle.
        $this->assertSame([1 => 0, 2 => 0, 3 => 0, 4 => 1], $points[0]['daftar']);
        $response->assertSee('data-coordinate-search', false);

        $totals = $response->viewData('totals');
        $this->assertSame([3, 2, 1, 7], [$totals['odp'], $totals['located'], $totals['unlocated'], $totals['port']]);
        $this->assertSame(['Terisi' => 3, 'Kosong' => 2, 'Isolir' => 1, 'Dismantle' => 1], $totals['ports']);

        // Angka di kotak status menghitung port, bukan ODP.
        $this->assertSame(['Terisi' => 3, 'Kosong' => 2, 'Isolir' => 1, 'Dismantle' => 1], $response->viewData('statusPorts'));
        $this->assertSame(3, $response->viewData('stationOdps'));
    }

    public function test_sales_sees_nothing_before_clock_in_and_has_header_buttons(): void
    {
        $sales = User::factory()->role(Roles::SALES)->create();

        $this->actingAs($sales)->get('/absen')->assertOk()->assertSee(route('odp-maps.index'));

        $response = $this->actingAs($sales)->get('/odp-maps')->assertOk()->assertSee(route('clock.show'))->assertSee('Clock-in dulu');
        $this->assertCount(0, $response->viewData('points'));
        $this->assertSame(0, $response->viewData('totals')['odp']);
    }

    public function test_sales_sees_only_duty_stations_chosen_at_clock_in(): void
    {
        $sales = User::factory()->role(Roles::SALES)->create(['provinsi' => 'Jawa Barat']);
        $attendance = Attendance::query()->create([
            'legacy_id' => 'ABS-1', 'user_id' => $sales->id, 'username' => $sales->username, 'nama_sales' => $sales->name,
            'tanggal' => now('Asia/Jakarta')->toDateString(), 'jam_in' => '08:00:00', 'stasiun_in' => 'Stasiun Cimahi',
        ]);

        $response = $this->actingAs($sales)->get('/odp-maps')->assertOk()->assertDontSee('Stasiun Bandung (Bandung)');
        $this->assertSame(['ODP-C'], $response->viewData('points')->pluck('kode')->all());
        $this->assertArrayNotHasKey('url', $response->viewData('points')[0]);

        // Memilih stasiun di luar stasiun bertugas lewat URL tidak membuka datanya.
        $forced = $this->actingAs($sales)->get("/odp-maps?station={$this->bandung->id}")->assertOk();
        $this->assertSame(['ODP-C'], $forced->viewData('points')->pluck('kode')->all());

        $attendance->update(['stasiun_in' => 'Stasiun Bandung, Stasiun Cimahi']);
        $both = $this->actingAs($sales)->get('/odp-maps')->assertOk();
        $this->assertSame(['ODP-A', 'ODP-C'], $both->viewData('points')->pluck('kode')->all());
        $this->assertSame(3, $both->viewData('totals')['odp']);
    }

    public function test_filters_by_station_and_by_status(): void
    {
        $byStation = $this->actingAs($this->admin)->get("/odp-maps?station={$this->bandung->id}")->assertOk();
        $this->assertSame(['ODP-A'], $byStation->viewData('points')->pluck('kode')->all());
        $this->assertSame([2, 1, 1], [$byStation->viewData('totals')['odp'], $byStation->viewData('totals')['located'], $byStation->viewData('totals')['unlocated']]);

        // ODP-A: Terisi + Kosong, ODP-B: Isolir + Kosong (tanpa koordinat), ODP-C: Dismantle, ODP-D: Kosong saja.
        $this->odp($this->bandung, 'ODP-D', [-6.92, 107.62], ['Kosong', 'Kosong']);
        $filter = function (string $station, array $statuses): array {
            $query = http_build_query(array_filter(['f' => 1, 'station' => $station, 'status' => $statuses]));
            $response = $this->actingAs($this->admin)->get("/odp-maps?{$query}")->assertOk();

            return [$response->viewData('points')->pluck('kode')->all(), $response->viewData('totals')['odp']];
        };

        // Filter tingkat port: ODP tampil bila punya minimal 1 port berstatus yang dicentang, walau port lainnya beda status.
        $this->assertSame([['ODP-A', 'ODP-D'], 3], $filter('', ['Kosong']));
        $this->assertSame([['ODP-A'], 1], $filter('', ['Terisi']));
        $this->assertSame([['ODP-C'], 2], $filter('', ['Isolir', 'Dismantle']));
        // ODP-B dihitung walau tidak digambar karena tanpa koordinat.
        $this->assertSame([[], 1], $filter((string) $this->bandung->id, ['Isolir']));

        // Total port hanya menghitung port berstatus yang dicentang.
        $kosong = $this->actingAs($this->admin)->get('/odp-maps?f=1&status[]=Kosong')->assertOk();
        $this->assertSame(4, $kosong->viewData('totals')['port']);
        $this->assertSame(['Terisi' => 0, 'Kosong' => 4, 'Isolir' => 0, 'Dismantle' => 0], $kosong->viewData('totals')['ports']);
        // Pie digambar dari port yang dicentang; data titik tetap membawa semua port untuk popup.
        $this->assertSame(['Terisi' => 3, 'Kosong' => 1, 'Isolir' => 0, 'Dismantle' => 0], $kosong->viewData('points')[0]['ports']);

        // Angka kotak status: jumlah port di stasiun terpilih, tidak terpengaruh centang yang sedang aktif.
        $counts = $this->actingAs($this->admin)->get("/odp-maps?f=1&station={$this->bandung->id}&status[]=Isolir")->assertOk();
        $this->assertSame(['Terisi' => 3, 'Kosong' => 4, 'Isolir' => 1, 'Dismantle' => 0], $counts->viewData('statusPorts'));

        // Form dikirim tanpa centang sama sekali: tidak ada ODP. Status tak dikenal juga diabaikan.
        $this->assertSame(0, $this->actingAs($this->admin)->get('/odp-maps?f=1')->assertOk()->viewData('totals')['odp']);
        $this->assertSame(0, $this->actingAs($this->admin)->get('/odp-maps?status=Rusak')->assertOk()->viewData('totals')['odp']);
    }

    /**
     * @param  array{0: float, 1: float}|null  $coordinate
     * @param  list<string>  $statuses
     */
    private function odp(Station $station, string $kode, ?array $coordinate, array $statuses): void
    {
        $odp = Odp::query()->create([
            'station_id' => $station->id, 'kode' => $kode, 'odc' => "ODC-{$kode}",
            'latitude' => $coordinate[0] ?? null, 'longitude' => $coordinate[1] ?? null,
        ]);
        foreach ($statuses as $i => $status) {
            $odp->ports()->create(['port' => $i + 1, 'status' => $status]);
        }
    }
}
