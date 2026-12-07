<?php

namespace Tests\Feature;

use App\Models\Odp;
use App\Models\OdpPort;
use App\Models\Station;
use App\Models\User;
use App\Support\Roles;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class OdpPortTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Station $station;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        $this->admin = User::factory()->role(Roles::ADMIN)->create();
        $this->station = Station::query()->create(['legacy_id' => 'STN-1', 'kota' => 'Bandung', 'nama' => 'Stasiun Bandung']);
    }

    public function test_port_can_be_added_edited_and_deleted_from_the_table(): void
    {
        $this->save(['kode' => 'odp-1', 'odc' => 'ODC-1', 'port' => '1', 'status_port' => 'Terisi', 'id_pelanggan' => '0812345678901234', 'latitude' => '-6.9', 'longitude' => '107.6'])
            ->assertOk()->assertSessionHas('status');
        $this->save(['kode' => 'ODP-1', 'odc' => 'ODC-1', 'port' => '2', 'status_port' => 'Kosong', 'latitude' => '-6.9', 'longitude' => '107.6'])->assertOk();

        $port = OdpPort::query()->where('port', 1)->sole();
        $this->get("/odp/{$this->station->id}")->assertOk()->assertSee('data-odp-table', false)->assertSee('0812345678901234');

        // Mengosongkan koordinat di satu baris berlaku untuk ODP-nya.
        $this->save(['kode' => 'ODP-1', 'odc' => 'ODC-1', 'port' => '1', 'status_port' => 'Isolir', 'id_pelanggan' => '0812345678901234'], $port)->assertOk();
        $this->assertSame('Isolir', $port->refresh()->status);
        $this->assertNull(Odp::query()->sole()->latitude);

        $this->delete("/odp/{$this->station->id}/ports/{$port->id}")->assertSessionHas('status');
        $this->assertSame(1, OdpPort::query()->count());

        $last = OdpPort::query()->sole();
        $this->delete("/odp/{$this->station->id}/ports/{$last->id}");
        $this->assertSame(0, Odp::query()->count());
    }

    public function test_invalid_values_are_rejected_with_the_import_rules(): void
    {
        $this->save(['kode' => 'ODP-1', 'odc' => 'ODC-1', 'port' => '1', 'status_port' => 'Kosong']);

        $this->save(['kode' => 'ODP-1', 'odc' => 'ODC-1', 'port' => '1', 'status_port' => 'Kosong'])
            ->assertStatus(422)->assertJsonFragment(['Port 1 di ODP ODP-1 sudah ada']);
        $this->save(['kode' => 'ODP-2', 'odc' => 'ODC-1', 'port' => '9', 'status_port' => 'Rusak'])
            ->assertStatus(422)->assertJsonCount(2, 'errors');
        $this->assertSame(1, OdpPort::query()->count());
    }

    public function test_moving_a_port_to_another_odp_removes_the_empty_one(): void
    {
        $this->save(['kode' => 'ODP-1', 'odc' => 'ODC-1', 'port' => '1', 'status_port' => 'Kosong']);
        $port = OdpPort::query()->sole();

        $this->save(['kode' => 'ODP-2', 'odc' => 'ODC-1', 'port' => '1', 'status_port' => 'Kosong'], $port)->assertOk();

        $this->assertSame(['ODP-2'], Odp::query()->pluck('kode')->all());
    }

    public function test_port_of_another_station_cannot_be_touched_and_viewers_cannot_edit(): void
    {
        $this->save(['kode' => 'ODP-1', 'odc' => 'ODC-1', 'port' => '1', 'status_port' => 'Kosong']);
        $port = OdpPort::query()->sole();
        $other = Station::query()->create(['legacy_id' => 'STN-2', 'kota' => 'Cimahi', 'nama' => 'Stasiun Cimahi']);

        $this->patchJson("/odp/{$other->id}/ports/{$port->id}", ['values' => []])->assertNotFound();
        $this->delete("/odp/{$other->id}/ports/{$port->id}")->assertNotFound();

        $viewer = User::factory()->role(Roles::PIC)->create();
        $this->actingAs($viewer)->patchJson("/odp/{$this->station->id}/ports/{$port->id}", ['values' => []])->assertForbidden();
        $this->get("/odp/{$this->station->id}")->assertOk()->assertDontSee('data-odp-table', false);
    }

    private function save(array $values, ?OdpPort $port = null): TestResponse
    {
        $this->actingAs($this->admin);

        return $port
            ? $this->patchJson("/odp/{$this->station->id}/ports/{$port->id}", ['values' => $values])
            : $this->postJson("/odp/{$this->station->id}/ports", ['values' => $values]);
    }
}
