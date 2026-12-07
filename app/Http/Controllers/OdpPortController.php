<?php

namespace App\Http\Controllers;

use App\Imports\OdpImport;
use App\Imports\RowContext;
use App\Models\Odp;
use App\Models\OdpPort;
use App\Models\Station;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Ubah langsung di tabel ODP satu stasiun. Aturannya sama persis dengan impor Excel
 * (OdpImport::parse), jadi data yang diketik dan data yang diimpor diperiksa dengan cara yang sama.
 */
class OdpPortController extends Controller
{
    /** Nama field dari tabel => nama kolom di template. */
    public const FIELDS = [
        'kode' => 'Kode ODP', 'odc' => 'ODC', 'port' => 'Port', 'status_port' => 'Status Port',
        'id_pelanggan' => 'ID Pelanggan', 'sn_ont' => 'SN ONT', 'remark' => 'Remark', 'status_odp' => 'Status ODP',
        'kota' => 'Kota/Kabupaten', 'kecamatan' => 'Kecamatan', 'kelurahan' => 'Kelurahan',
        'latitude' => 'Latitude', 'longitude' => 'Longitude', 'keterangan' => 'Keterangan ODP', 'link_maps' => 'Link Maps',
    ];

    public function store(Request $request, Station $station): JsonResponse
    {
        return $this->persist($request, $station, null);
    }

    public function update(Request $request, Station $station, OdpPort $port): JsonResponse
    {
        $this->ensureBelongs($station, $port);

        return $this->persist($request, $station, $port);
    }

    public function destroy(Station $station, OdpPort $port): RedirectResponse
    {
        $this->ensureBelongs($station, $port);
        $odp = $port->odp;

        DB::transaction(function () use ($port, $odp) {
            $port->delete();
            // ODP tanpa port tidak punya arti lagi, jadi ikut dihapus.
            if (! $odp->ports()->exists()) {
                $odp->delete();
            }
        });

        return back()->with('status', "Port {$port->port} ODP {$odp->kode} dihapus.");
    }

    private function persist(Request $request, Station $station, ?OdpPort $port): JsonResponse
    {
        $cells = [];
        foreach (self::FIELDS as $field => $column) {
            $cells[$column] = trim((string) $request->input("values.{$field}", ''));
        }

        $import = (new OdpImport)->withStation($station);
        $import->boot();
        $row = new RowContext(0, $cells);
        $attributes = $import->parse($row);

        if ($attributes !== null) {
            $taken = OdpPort::query()
                ->where('port', $attributes['port']['port'])
                ->whereHas('odp', fn ($q) => $q->where('kode', $attributes['kode']))
                ->when($port, fn ($q) => $q->whereKeyNot($port->id))
                ->exists();
            if ($taken) {
                $row->errors[] = "Port {$attributes['port']['port']} di ODP {$attributes['kode']} sudah ada";
            }
        }

        if ($row->failed()) {
            return response()->json(['errors' => $row->errors], 422);
        }

        DB::transaction(function () use ($attributes, $port) {
            $previous = $port?->odp;

            // Isian tingkat ODP berlaku untuk semua port di ODP itu, termasuk yang dikosongkan.
            $odp = Odp::query()->firstOrNew(['kode' => $attributes['kode']]);
            $odp->fill($attributes['odp'])->save();

            ($port ?? new OdpPort)->fill($attributes['port'] + ['odp_id' => $odp->id])->save();

            if ($previous && $previous->id !== $odp->id && ! $previous->ports()->exists()) {
                $previous->delete();
            }
        });

        $message = "Port {$attributes['port']['port']} ODP {$attributes['kode']} ".($port ? 'diperbarui.' : 'ditambahkan.');
        if ($row->warnings !== []) {
            $message .= ' Perlu dicek: '.implode(', ', $row->warnings).'.';
        }
        session()->flash('status', $message);

        return response()->json(['message' => $message]);
    }

    private function ensureBelongs(Station $station, OdpPort $port): void
    {
        abort_unless($port->odp?->station_id === $station->id, 404);
    }
}
