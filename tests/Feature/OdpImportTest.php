<?php

namespace Tests\Feature;

use App\Imports\OdpImport;
use App\Models\Odp;
use App\Models\OdpPort;
use App\Models\Station;
use App\Models\User;
use App\Support\Roles;
use App\Support\XlsxWriter;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;
use ZipArchive;

class OdpImportTest extends TestCase
{
    use RefreshDatabase;

    private const HEADER = 'No;Kode ODP;ODC;Port;Status Port;ID Pelanggan;SN ONT;Latitude;Longitude;Link Maps';

    private User $admin;

    private Station $station;

    private Station $other;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(RolesSeeder::class);
        $this->admin = User::factory()->role(Roles::ADMIN)->create();
        $this->station = Station::query()->create(['legacy_id' => 'STN-1', 'kota' => 'Bandung', 'nama' => 'Stasiun Bandung']);
        $this->other = Station::query()->create(['legacy_id' => 'STN-2', 'kota' => 'Cimahi', 'nama' => 'Stasiun Cimahi']);
    }

    public function test_valid_file_is_imported_into_its_station_then_updated_by_reimport(): void
    {
        $this->import([
            '1;odp-1;odc-1;1;terisi;ID001;SN001;-6.9;107.6;',
            '2;ODP-1;ODC-1;2;Kosong;;;;;',
        ])->assertRedirect("/odp/{$this->station->id}")->assertSessionHas('status');

        $odp = Odp::query()->sole();
        $this->assertSame(['ODP-1', 'ODC-1', $this->station->id, -6.9], [$odp->kode, $odp->odc, $odp->station_id, $odp->latitude]);
        $this->assertSame(['Terisi', 'Kosong'], OdpPort::query()->orderBy('port')->pluck('status')->all());
        $this->get("/odp/{$this->station->id}")->assertOk()->assertSee('ODP-1')->assertSee('ID001')->assertSee('Buka peta');
        $this->get("/odp/{$this->other->id}")->assertOk()->assertDontSee('ODP-1');
        $this->get('/odp')->assertOk()->assertSee('Stasiun Bandung')->assertSee('Stasiun Cimahi');

        $this->import(['1;ODP-1;ODC-1;1;Dismantle;;;;;']);
        $port = OdpPort::query()->where('port', 1)->sole();
        $this->assertSame(['Dismantle', null], [$port->status, $port->id_pelanggan]);
        $this->assertSame(-6.9, $odp->refresh()->latitude);
        $this->assertSame(2, OdpPort::query()->count());
    }

    public function test_sn_ont_can_hold_many_serial_numbers_but_id_pelanggan_stays_short(): void
    {
        $serials = collect(range(1, 25))->map(fn (int $n) => sprintf('ZTEGC%07d', $n))->implode(' / ');
        $this->assertGreaterThan(60, strlen($serials));

        $this->import(["1;ODP-1;ODC-1;1;Terisi;ID001;{$serials};;;"])->assertSessionHas('status');
        $this->assertSame($serials, OdpPort::query()->sole()->sn_ont);
        $this->get("/odp/{$this->station->id}")->assertOk()->assertSee('ZTEGC0000025');

        $this->import(['1;ODP-1;ODC-1;1;Terisi;'.str_repeat('9', 61).';SN001;;;'])->assertSessionHas('error');
        $this->import(['1;ODP-1;ODC-1;1;Terisi;ID001;'.str_repeat('Z', OdpImport::MAX_SN_ONT + 1).';;;'])->assertSessionHas('error');
        $this->assertSame($serials, OdpPort::query()->sole()->sn_ont);
    }

    public function test_station_list_totals_coordinates_and_ports_per_column(): void
    {
        $this->import(['1;ODP-1;ODC-1;1;Terisi;ID001;;-6.9;107.6;', '2;ODP-1;ODC-1;2;Kosong;;;;;', '3;ODP-2;ODC-1;1;Isolir;ID002;;;;']);

        $this->get('/odp')
            ->assertViewHas('totals', fn (array $t) => [$t['odp'], $t['located'], $t['port'], $t['status']['Kosong']] === [2, 1, 3, 1])
            ->assertViewHas('stations', fn ($stations) => [$stations->first()->odps_count, $stations->first()->located_count] === [2, 1]);
        $this->get("/odp/{$this->station->id}")->assertSee('Kembali')->assertSee('href="'.url('/odp').'"', false);
    }

    public function test_one_bad_row_rejects_the_whole_file(): void
    {
        $bad = [
            'ODP-2;ODC-1;9;Terisi;;;;;',
            'ODP-2;ODC-1;1;Rusak;;;;;',
            'ODP-2;ODC-1;1;Terisi;;;-6.9;;',
            'ODP-2;ODC-1;1;Terisi;;;;;javascript:alert(1)',
            'ODP-1;ODC-1;1;Terisi;;;;;',
            'ODP-1;ODC-9;2;Terisi;;;;;',
        ];

        foreach ($bad as $row) {
            $this->import(['1;ODP-1;ODC-1;1;Terisi;ID001;;;;', '2;'.$row])->assertSessionHas('error');
            $this->assertSame(0, Odp::query()->count(), $row);
        }
    }

    public function test_odp_and_odc_of_another_station_are_rejected(): void
    {
        $this->import(['1;ODP-1;ODC-1;1;Kosong;;;;;']);

        $this->import(['1;ODP-1;ODC-7;1;Kosong;;;;;'], $this->other)->assertSessionHas('error');
        $this->import(['1;ODP-9;ODC-1;1;Kosong;;;;;'], $this->other)->assertSessionHas('error');
        $this->assertSame(1, Odp::query()->count());
    }

    public function test_odc_cannot_have_more_than_four_odps_including_stored_ones(): void
    {
        $this->import(array_map(fn (int $i) => "{$i};ODP-{$i};ODC-1;1;Kosong;;;;;", range(1, 4)));
        $this->assertSame(4, Odp::query()->count());

        $this->import(['1;ODP-5;ODC-1;1;Kosong;;;;;'])->assertSessionHas('error');
        $this->assertSame(4, Odp::query()->count());
    }

    public function test_downloaded_excel_template_can_be_filled_and_imported(): void
    {
        $this->import(['1;ODP-1;ODC-1;1;Terisi;0812345678901234;;;;']);

        $path = $this->downloadTemplate($this->station);
        $sheets = $this->sheetNames($path);
        $this->assertSame(['ODP', 'Data Stasiun', 'Panduan'], $sheets);
        $this->assertStringContainsString('Stasiun Cimahi', $this->part($path, 'xl/worksheets/sheet2.xml'));
        $odpSheet = $this->part($path, 'xl/worksheets/sheet1.xml');
        $this->assertStringContainsString('0812345678901234', $odpSheet);
        $this->assertStringContainsString('<dataValidation type="list"', $odpSheet);

        // Isi satu baris kosong pertama di bawah data yang sudah ada, seperti yang dilakukan pengguna di Excel.
        $this->fillRow($path, 8, ['2', 'ODP-1', 'ODC-1', '2', 'Kosong']);
        $this->uploadFile($path, 'odp.xlsx', $this->station)->assertSessionHas('status');

        $this->assertSame(['0812345678901234', null], OdpPort::query()->orderBy('port')->pluck('id_pelanggan')->all());
    }

    public function test_all_stations_template_is_one_file_that_imports_back(): void
    {
        $this->import(['1;ODP-1;ODC-1;1;Terisi;0812345678901234;;;;']);
        $this->import(['1;ODP-9;ODC-9;1;Kosong;;;;;'], $this->other);

        $response = $this->actingAs($this->admin)->get('/odp/templates')->assertOk()->assertDownload();
        $this->assertStringContainsString('template-odp-semua-stasiun-', (string) $response->headers->get('content-disposition'));
        $path = tempnam(sys_get_temp_dir(), 'xlsx').'.xlsx';
        copy($response->baseResponse->getFile()->getPathname(), $path);
        $sheet = $this->part($path, 'xl/worksheets/sheet1.xml');
        foreach (['Template semua stasiun', '>Stasiun<', 'Stasiun Bandung', 'Stasiun Cimahi', 'ODP-1', 'ODP-9', '0812345678901234'] as $text) {
            $this->assertStringContainsString($text, $sheet);
        }

        // Baris 7-8 berisi data tersimpan; baris 9 baris kosong pertama.
        $this->fillRow($path, 9, ['3', 'Stasiun Cimahi', 'ODP-9', 'ODC-9', '2', 'Terisi']);
        $this->uploadAll($path, 'semua.xlsx')->assertRedirect('/odp')->assertSessionHas('status');
        $this->assertSame(3, OdpPort::query()->count());
        $this->assertSame(['Kosong', 'Terisi'], OdpPort::query()->whereHas('odp', fn ($q) => $q->where('kode', 'ODP-9'))->orderBy('port')->pluck('status')->all());

        // Template satu stasiun ditolak di impor semua stasiun, dan sebaliknya.
        $this->uploadAll($this->downloadTemplate($this->station), 'satu.xlsx')->assertSessionHas('error');
        $this->uploadFile($path, 'semua.xlsx', $this->station)->assertSessionHas('error');
    }

    public function test_all_stations_file_replaces_ports_and_moves_odps_between_stations(): void
    {
        $this->import(['1;ODP-1;ODC-1;1;Terisi;ID001;;-6.9;107.6;', '2;ODP-1;ODC-1;2;Kosong;;;;;']);

        $this->importAll([
            '1;Stasiun Cimahi;ODP-1;ODC-1;1;Kosong;;;;;',
            '2;stasiun bandung;ODP-2;ODC-2;1;Isolir;ID002;;;;',
        ])->assertSessionHas('status');

        $odp = Odp::query()->where('kode', 'ODP-1')->sole();
        $this->assertSame([$this->other->id, -6.9], [$odp->station_id, $odp->latitude]);
        $this->assertSame(['Kosong', 'Kosong'], $odp->ports()->orderBy('port')->pluck('status')->all());
        $this->assertNull($odp->ports()->where('port', 1)->value('id_pelanggan'));
        $this->assertSame($this->station->id, Odp::query()->where('kode', 'ODP-2')->value('station_id'));
        $this->assertSame(3, OdpPort::query()->count());

        foreach ([
            ['1;Stasiun Garut;ODP-3;ODC-3;1;Kosong;;;;;'],
            ['1;Stasiun Bandung;ODP-3;ODC-3;1;Kosong;;;;;', '2;Stasiun Cimahi;ODP-4;ODC-3;1;Kosong;;;;;'],
            ['1;Stasiun Bandung;ODP-3;ODC-3;1;Kosong;;;;;', '2;Stasiun Cimahi;ODP-3;ODC-3;2;Kosong;;;;;'],
        ] as $rows) {
            $this->importAll($rows)->assertSessionHas('error');
        }
        $this->assertSame(0, Odp::query()->where('kode', 'ODP-3')->count());
    }

    public function test_delete_everything_removes_all_odps_but_keeps_stations(): void
    {
        $this->import(['1;ODP-1;ODC-1;1;Kosong;;;;;']);
        $this->import(['1;ODP-9;ODC-9;1;Kosong;;;;;'], $this->other);
        $this->get('/odp')->assertSee('Hapus semua ODP')->assertSee('Impor semua stasiun');

        $this->actingAs(User::factory()->role(Roles::PIC)->create())->delete('/odp')->assertForbidden();
        $this->assertSame(2, Odp::query()->count());

        $this->actingAs($this->admin)->delete('/odp')->assertRedirect('/odp')->assertSessionHas('status');
        $this->assertSame([0, 0, 2], [Odp::query()->count(), OdpPort::query()->count(), Station::query()->count()]);
    }

    public function test_template_of_another_station_is_refused(): void
    {
        $path = $this->downloadTemplate($this->other);
        $this->fillRow($path, 7, ['1', 'ODP-1', 'ODC-1', '1', 'Kosong']);

        $location = $this->actingAs($this->admin)->post('/import', [
            'target' => 'odp', 'mode' => 'upsert', 'station' => $this->station->id,
            'file' => new UploadedFile($path, 'odp.xlsx', null, null, true),
        ])->headers->get('Location');
        $this->get($location)->assertOk()->assertSee('template untuk stasiun Stasiun Cimahi');
        $this->post($location)->assertSessionHas('error');
        $this->assertSame(0, Odp::query()->count());
    }

    public function test_odp_needs_a_station_and_is_hidden_from_general_import(): void
    {
        $this->actingAs($this->admin)->post('/import', [
            'target' => 'odp', 'mode' => 'upsert', 'file' => UploadedFile::fake()->createWithContent('odp.csv', self::HEADER."\n"),
        ])->assertSessionHasErrors('station');
        $this->get('/import/template/odp')->assertNotFound();
        $this->get('/import')->assertOk()->assertDontSee('Kolom sheet ODP');
    }

    public function test_export_contains_only_saved_rows_and_can_be_reimported(): void
    {
        $this->import(['1;ODP-1;ODC-1;1;Terisi;ID001;;;;', '2;ODP-1;ODC-1;2;Kosong;;;;;']);

        $response = $this->get("/odp/{$this->station->id}/export")->assertOk()->assertDownload();
        $this->assertStringContainsString('export-odp-stasiun-bandung-', (string) $response->headers->get('content-disposition'));
        $path = tempnam(sys_get_temp_dir(), 'xlsx').'.xlsx';
        copy($response->baseResponse->getFile()->getPathname(), $path);
        $this->assertSame(2, substr_count($this->part($path, 'xl/worksheets/sheet1.xml'), 'ODP-1'));
        $this->assertStringNotContainsString('<row r="9"', $this->part($path, 'xl/worksheets/sheet1.xml'));

        $this->uploadFile($path, 'export.xlsx', $this->station)->assertSessionHas('status');
        $this->assertSame(2, OdpPort::query()->count());
    }

    public function test_delete_all_removes_only_that_station(): void
    {
        $this->import(['1;ODP-1;ODC-1;1;Kosong;;;;;', '2;ODP-2;ODC-1;1;Kosong;;;;;']);
        $this->import(['1;ODP-9;ODC-9;1;Kosong;;;;;'], $this->other);

        $this->delete("/odp/{$this->station->id}")->assertRedirect("/odp/{$this->station->id}")->assertSessionHas('status');

        $this->assertSame(['ODP-9'], Odp::query()->pluck('kode')->all());
        $this->assertSame(1, OdpPort::query()->count());
        $this->delete("/stations/{$this->station->id}")->assertSessionMissing('error');
    }

    public function test_station_with_odp_cannot_be_deleted(): void
    {
        $this->import(['1;ODP-1;ODC-1;1;Kosong;;;;;']);

        $this->delete("/stations/{$this->station->id}")->assertSessionHas('error');
        $this->assertModelExists($this->station);
    }

    private function import(array $rows, ?Station $station = null): TestResponse
    {
        $path = tempnam(sys_get_temp_dir(), 'csv');
        file_put_contents($path, self::HEADER."\n".implode("\n", $rows)."\n");

        return $this->uploadFile($path, 'odp.csv', $station ?? $this->station);
    }

    private function uploadFile(string $path, string $name, Station $station): TestResponse
    {
        $location = $this->actingAs($this->admin)->post('/import', [
            'target' => 'odp', 'mode' => 'upsert', 'station' => $station->id,
            'file' => new UploadedFile($path, $name, null, null, true),
        ])->assertSessionHasNoErrors()->headers->get('Location');
        $this->get($location)->assertOk();

        return $this->post($location);
    }

    private function importAll(array $rows): TestResponse
    {
        $path = tempnam(sys_get_temp_dir(), 'csv');
        file_put_contents($path, 'No;Stasiun;Kode ODP;ODC;Port;Status Port;ID Pelanggan;SN ONT;Latitude;Longitude;Link Maps'."\n".implode("\n", $rows)."\n");

        return $this->uploadAll($path, 'semua.csv');
    }

    private function uploadAll(string $path, string $name): TestResponse
    {
        $location = $this->actingAs($this->admin)->post('/import', [
            'target' => 'odp-all', 'mode' => 'upsert',
            'file' => new UploadedFile($path, $name, null, null, true),
        ])->assertSessionHasNoErrors()->headers->get('Location');
        $this->get($location)->assertOk();

        return $this->post($location);
    }

    private function downloadTemplate(Station $station): string
    {
        $response = $this->actingAs($this->admin)->get("/odp/{$station->id}/template")->assertOk()->assertDownload();
        $path = tempnam(sys_get_temp_dir(), 'xlsx').'.xlsx';
        copy($response->baseResponse->getFile()->getPathname(), $path);

        return $path;
    }

    /** @return list<string> */
    private function sheetNames(string $path): array
    {
        preg_match_all('/<sheet name="([^"]+)"/', $this->part($path, 'xl/workbook.xml'), $match);

        return $match[1];
    }

    private function part(string $path, string $name): string
    {
        $zip = new ZipArchive;
        $zip->open($path);
        $content = (string) $zip->getFromName($name);
        $zip->close();

        return $content;
    }

    /** Mengganti isi satu baris sheet pertama, seperti hasil mengetik di Excel. */
    private function fillRow(string $path, int $number, array $values): void
    {
        $cells = '';
        foreach ($values as $i => $value) {
            $cells .= '<c r="'.XlsxWriter::column($i).$number.'" t="inlineStr"><is><t>'.$value.'</t></is></c>';
        }
        $xml = preg_replace('#<row r="'.$number.'"[^>]*>.*?</row>#s', '<row r="'.$number.'">'.$cells.'</row>', $this->part($path, 'xl/worksheets/sheet1.xml'), 1);

        $zip = new ZipArchive;
        $zip->open($path);
        $zip->addFromString('xl/worksheets/sheet1.xml', $xml);
        $zip->close();
    }
}
