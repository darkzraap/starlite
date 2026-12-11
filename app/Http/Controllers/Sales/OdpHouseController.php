<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Models\AttendanceOdp;
use App\Models\OdpHouse;
use App\Services\AttendanceRejected;
use App\Services\OdpHouseService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** Rumah yang dikunjungi di sekitar ODP: tambah (Rumah 1, 2, ...), ubah hasilnya, dan hapus. */
class OdpHouseController extends Controller
{
    public function __construct(private OdpHouseService $houses) {}

    public function store(Request $request, AttendanceOdp $visit): RedirectResponse
    {
        $data = $this->validated($request, $visit, withLocation: true);
        if (is_string($data)) {
            return back()->with('error', $data);
        }

        try {
            $house = $this->houses->add($request->user(), $visit, $data);
        } catch (AttendanceRejected $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', 'Rumah '.OdpHouseService::number($house)." di {$visit->kode} tersimpan: {$house->label()}.");
    }

    public function update(Request $request, OdpHouse $house): RedirectResponse
    {
        $data = $this->validated($request, $house->visit);
        if (is_string($data)) {
            return back()->with('error', $data);
        }

        try {
            $house = $this->houses->update($request->user(), $house, $data);
        } catch (AttendanceRejected $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', 'Rumah '.OdpHouseService::number($house)." di {$house->visit->kode} diubah: {$house->label()}.");
    }

    public function followUp(Request $request, OdpHouse $house): RedirectResponse
    {
        $data = $request->validate(['catatan' => ['nullable', 'string', 'max:500']], [
            'catatan.max' => 'Catatan follow up maksimal 500 karakter.',
        ]);

        try {
            $this->houses->followUp($request->user(), $house, $data['catatan'] ?? null);
        } catch (AttendanceRejected $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', 'Follow up '.($house->nama ?: 'prospek').' tercatat. Prospek ini tidak muncul lagi di pengingat.');
    }

    public function destroy(Request $request, OdpHouse $house): RedirectResponse
    {
        $label = 'Rumah '.OdpHouseService::number($house)." di {$house->visit->kode}";

        try {
            $this->houses->remove($request->user(), $house);
        } catch (AttendanceRejected $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', "{$label} dihapus. Nomor rumah setelahnya ikut bergeser.");
    }

    /**
     * Galat ditampilkan sebagai pesan di atas halaman, karena formnya pop up yang dipakai bersama semua ODP.
     *
     * @return array<string, mixed>|string data yang lolos, atau pesan galat pertama
     */
    private function validated(Request $request, AttendanceOdp $visit, bool $withLocation = false): array|string
    {
        // Visit kembali paling cepat di hari kunjungan itu, paling lambat setahun setelahnya.
        $visitDate = $visit->attendance->tanggal->toImmutable();
        // Lokasi hanya dikirim saat rumah dicatat; mengubah hasil tidak memindahkan titiknya.
        $location = $withLocation ? [
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
            'akurasi' => ['nullable', 'numeric', 'min:0'],
        ] : [];

        $ditolak = $request->input('hasil') === OdpHouse::DITOLAK;
        $tolak = $ditolak ? $request->input('tolak') : null;
        $withCid = in_array($request->input('hasil'), OdpHouse::WITH_CID, true);
        $house = $request->route('house');

        $validator = Validator::make($request->all(), [
            'hasil' => ['required', Rule::in(OdpHouse::HASIL)],
            'tolak' => [Rule::requiredIf($ditolak), 'nullable', Rule::in(OdpHouse::TOLAK)],
            'cid' => [
                Rule::requiredIf($withCid), 'nullable', 'string', 'max:50', 'regex:/^[A-Za-z0-9][A-Za-z0-9.\/_-]*$/',
                // CID yang sama tidak boleh dicatat dua kali di absensi yang sama (mis. tersimpan ganda karena tekan dua kali).
                function (string $attribute, mixed $value, \Closure $fail) use ($withCid, $visit, $house) {
                    $used = $withCid ? $visit->attendance->odpHouses()
                        ->first(fn (OdpHouse $h) => strcasecmp((string) $h->cid, trim((string) $value)) === 0 && $h->id !== $house?->id) : null;
                    if ($used) {
                        $fail('CID '.strtoupper(trim($value)).' sudah dicatat di Rumah '.OdpHouseService::number($used).' '.$used->visit->kode.'.');
                    }
                },
            ],
            'alasan' => [Rule::requiredIf($tolak === OdpHouse::TIDAK_BERMINAT), 'nullable', 'string', 'min:3', 'max:500'],
            'nama' => [Rule::requiredIf($tolak === OdpHouse::PROSPEK), 'nullable', 'string', 'max:100'],
            'no_hp' => [Rule::requiredIf($tolak === OdpHouse::PROSPEK), 'nullable', 'string', 'max:20', 'regex:/^\+?[0-9][0-9 \-]{6,}[0-9]$/'],
            'alamat' => [Rule::requiredIf($tolak === OdpHouse::PROSPEK), 'nullable', 'string', 'max:500'],
            'catatan' => ['nullable', 'string', 'max:1000'],
            'tanggal_kembali' => [
                Rule::requiredIf($tolak === OdpHouse::PROSPEK), 'nullable', 'date_format:Y-m-d',
                'after_or_equal:'.$visitDate->toDateString(), 'before_or_equal:'.$visitDate->addYear()->toDateString(),
            ],
            ...$location,
        ], [
            'lat.required' => 'Lokasi belum terbaca. Aktifkan GPS dan izinkan akses lokasi, lalu simpan lagi.',
            'lng.required' => 'Lokasi belum terbaca. Aktifkan GPS dan izinkan akses lokasi, lalu simpan lagi.',
            'hasil.required' => 'Pilih hasil kunjungan rumah: WO, HC, atau Ditolak.',
            'tolak.required' => 'Pilih jenis penolakan: Tidak berminat atau Prospek.',
            'cid.required' => 'Isi CID pelanggan untuk rumah WO atau HC.',
            'cid.regex' => 'CID hanya boleh berisi huruf, angka, titik, garis miring, garis bawah, dan tanda hubung, tanpa spasi.',
            'no_hp.regex' => 'No HP hanya boleh berisi angka, spasi, tanda hubung, dan + di depan.',
            'tanggal_kembali.required' => 'Isi tanggal visit kembali untuk prospek ini.',
            'tanggal_kembali.after_or_equal' => 'Tanggal visit kembali tidak boleh sebelum hari kunjungan ini.',
            'tanggal_kembali.before_or_equal' => 'Tanggal visit kembali paling lambat satu tahun dari hari kunjungan ini.',
        ], [
            'hasil' => 'hasil', 'tolak' => 'jenis penolakan', 'cid' => 'CID', 'alasan' => 'alasan tidak berminat',
            'nama' => 'nama', 'no_hp' => 'no HP', 'alamat' => 'alamat', 'catatan' => 'catatan', 'tanggal_kembali' => 'tanggal visit kembali',
        ]);

        return $validator->fails() ? $validator->errors()->first() : $validator->validated();
    }
}
