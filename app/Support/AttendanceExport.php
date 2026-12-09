<?php

namespace App\Support;

use App\Models\Attendance;
use App\Models\AttendanceOdp;
use App\Models\OdpHouse;
use App\Models\OdpPort;
use App\Models\User;
use App\Support\XlsxWriter as X;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Excel Attendance Harian untuk satu tanggal.
 * Sheet Absensi: satu baris per sales (semua kolom tabel plus lokasi, foto, GPS, Customer ID).
 * Sheet Kunjungan ODP: satu baris per ODP. Sheet Rumah: satu baris per rumah yang dikunjungi, dengan kontak prospek.
 * Sheet Belum Clock-In dan Ringkasan per PIC.
 */
final class AttendanceExport
{
    /** Baris header di sheet data. Baris di atasnya judul dan catatan. */
    private const HEADER_ROW = 4;

    /**
     * @param  array{date: CarbonImmutable, rows: Collection<int, Attendance>, missing: Collection<int, array{user: User, leave: mixed}>, stats: array<string, int>, picByUsername: Collection<string, ?string>, km: Collection<string, mixed>, scope: string, filters: list<string>, by: string}  $data
     */
    public function save(string $path, array $data): void
    {
        $pic = fn (string $username) => $data['picByUsername'][strtolower($username)] ?? null;
        $subtitle = $data['date']->translatedFormat('l, d F Y').' · '.$data['scope'];

        [$attendance, $attendanceOptions] = $this->attendanceSheet($data['rows'], $data['km'], $pic, $subtitle);
        [$visits, $visitOptions] = $this->visitSheet($data['rows'], $pic, $subtitle);
        [$houses, $houseOptions] = $this->houseSheet($data['rows'], $pic, $subtitle);
        [$missing, $missingOptions] = $this->missingSheet($data['missing'], $subtitle);

        (new X)
            ->sheet('Absensi', $attendance, $attendanceOptions)
            ->sheet('Kunjungan ODP', $visits, $visitOptions)
            ->sheet('Rumah', $houses, $houseOptions)
            ->sheet('Belum Clock-In', $missing, $missingOptions)
            ->sheet('Ringkasan', $this->summarySheet($data, $pic), ['widths' => [26, 12, 12, 14, 12, 12, 12, 12, 14, 14]])
            ->save($path);
    }

    public static function filename(CarbonImmutable $date): string
    {
        return 'attendance-harian-'.$date->format('Y-m-d').'-diunduh-'.CarbonImmutable::now('Asia/Jakarta')->format('Ymd-Hi').'.xlsx';
    }

    /** @return array{0: array, 1: array} */
    private function attendanceSheet(Collection $rows, Collection $km, callable $pic, string $subtitle): array
    {
        // [judul, gaya sel, lebar]
        $columns = [
            ['No', X::CELL, 5], ['ID Absen', X::CELL_TEXT, 22], ['Tanggal', X::CELL, 11], ['Username', X::CELL_TEXT, 16], ['Nama Sales', X::CELL, 22],
            ['Kontrak', X::CELL, 11], ['PIC', X::CELL, 16], ['Provinsi', X::CELL, 16], ['Zona', X::CELL, 7], ['Stasiun akun', X::CELL, 20],
            ['Jam clock-in', X::CELL, 11], ['Status clock-in', X::CELL, 14], ['Jam clock-out', X::CELL, 11], ['Status clock-out', X::CELL, 16], ['Durasi kerja', X::CELL, 15],
            ['Clock-out susulan dikirim', X::CELL, 16], ['Alasan clock-out susulan', X::CELL, 36],
            ['Plan: stasiun bertugas', X::CELL, 24], ['Plan: rencana wilayah', X::CELL, 26], ['Plan: target visit', X::CELL, 10], ['Plan: target HC', X::CELL, 10],
            ['Plan: jumlah ODP', X::CELL, 10], ['Plan: kode ODP', X::CELL_TEXT, 30],
            ['Aktual: stasiun dikunjungi', X::CELL, 24], ['Aktual: realisasi wilayah', X::CELL, 26], ['Aktual: jumlah ODP evidence', X::CELL, 12],
            ['Aktual: kode ODP evidence', X::CELL_TEXT, 30], ['ODP tanpa evidence', X::CELL_TEXT, 26], ['ODP plan dihapus', X::CELL_TEXT, 22], ['Alasan tidak mengunjungi ODP', X::CELL, 36],
            ['Rumah dikunjungi', X::CELL, 10], ['Realisasi WO', X::CELL, 10], ['Realisasi HC', X::CELL, 10], ['Ditolak', X::CELL, 9],
            ['Ditolak: tidak berminat', X::CELL, 11], ['Ditolak: prospek', X::CELL, 10], ['Customer ID', X::CELL_TEXT, 30],
            ['Jarak tempuh GPS (km)', X::CELL, 12], ['Koordinat clock-in', X::CELL_TEXT, 24], ['Maps clock-in', X::CELL, 34], ['Koordinat clock-out', X::CELL_TEXT, 24],
            ['Maps clock-out', X::CELL, 34], ['Foto clock-in', X::CELL, 34], ['Foto clock-out', X::CELL, 34], ['Input manual', X::CELL, 40],
        ];

        $sheet = $this->head('Attendance Harian', $subtitle, 'Satu baris untuk satu sales. Jam sesuai zona waktu provinsi sales. Rumah, WO, HC, dan ditolak dihitung dari data rumah di Kunjungan ODP (rinciannya di sheet Rumah). Link foto bisa dibuka setelah masuk ke STARLITE.', $columns);

        foreach ($rows->values() as $i => $a) {
            $zone = Timezone::forProvinsi($a->provinsi)['label'];
            $active = $a->odpActive();
            $manual = collect([$a->koordinat_in, $a->koordinat_out])
                ->filter(fn ($c) => str_starts_with((string) $c, 'MANUAL'))->implode(' | ');
            $houses = $a->houseCounts();
            $hasHouses = $houses['rumah'] > 0;

            $values = [
                $i + 1, $a->legacy_id, $a->tanggal->format('d/m/Y'), $a->username, $a->nama_sales,
                $a->status_sales, $pic($a->username), $a->provinsi, $zone, $a->stasiun,
                $this->hm($a->jam_in), $this->statusIn($a), $this->hm($a->jam_out), $this->statusOut($a), $this->duration($a),
                $a->isLateOut() ? $a->late_out_at?->timezone(Timezone::forProvinsi($a->provinsi)['tz'])->format('d/m/Y H:i').' '.$zone : null,
                $a->late_out_reason,
                $a->stasiun_in ?: $a->stasiun, $a->visit_kemana_in, $a->target_visit, $a->target_closing_hc,
                $a->odpPlan()->count(), $a->odpPlan()->pluck('kode')->implode(', '),
                $a->stasiun_out, $a->visit_kemana_out, $a->odpDone()->count(),
                $a->odpDone()->pluck('kode')->implode(', '),
                $active->reject(fn (AttendanceOdp $v) => $v->hasEvidence())->pluck('kode')->implode(', '),
                $a->odpPlan()->reject(fn (AttendanceOdp $v) => $v->isActive())->pluck('kode')->implode(', '),
                $a->odp_skip_reason,
                $hasHouses ? $houses['rumah'] : null, $a->aktual_wo, $a->aktual_hc, $a->aktual_ditolak,
                $hasHouses ? $houses['tidak_berminat'] : null, $hasHouses ? $houses['prospek'] : null, $a->cid_list,
                isset($km[$a->legacy_id]) ? round((float) $km[$a->legacy_id], 2) : null,
                str_starts_with((string) $a->koordinat_in, 'MANUAL') ? null : $a->koordinat_in, $a->maps_in,
                str_starts_with((string) $a->koordinat_out, 'MANUAL') ? null : $a->koordinat_out, $a->maps_out,
                $this->photoUrl($a, 'in'), $this->photoUrl($a, 'out'), $manual ?: null,
            ];
            $sheet[] = $this->cells($values, $columns);
        }

        // Baris total untuk kolom angka, dicari lewat judul kolom supaya tidak bergeser saat kolom ditambah.
        $total = array_fill(0, count($columns), null);
        $at = array_flip(array_column($columns, 0));
        foreach ([
            'No' => 'Total',
            'Nama Sales' => $rows->count().' sales',
            'Plan: target visit' => $rows->sum(fn (Attendance $a) => (int) $a->target_visit),
            'Plan: target HC' => $rows->sum(fn (Attendance $a) => (int) $a->target_closing_hc),
            'Plan: jumlah ODP' => $rows->sum(fn (Attendance $a) => $a->odpPlan()->count()),
            'Aktual: jumlah ODP evidence' => $rows->sum(fn (Attendance $a) => $a->odpDone()->count()),
            'Rumah dikunjungi' => $rows->sum(fn (Attendance $a) => $a->odpHouses()->count()),
            'Realisasi WO' => $rows->sum(fn (Attendance $a) => (int) $a->aktual_wo),
            'Realisasi HC' => $rows->sum(fn (Attendance $a) => (int) $a->aktual_hc),
            'Ditolak' => $rows->sum(fn (Attendance $a) => (int) $a->aktual_ditolak),
            'Ditolak: tidak berminat' => $rows->sum(fn (Attendance $a) => $a->houseCounts()['tidak_berminat']),
            'Ditolak: prospek' => $rows->sum(fn (Attendance $a) => $a->houseCounts()['prospek']),
            'Jarak tempuh GPS (km)' => round((float) $rows->sum(fn (Attendance $a) => (float) ($km[$a->legacy_id] ?? 0)), 2),
        ] as $title => $value) {
            $total[$at[$title]] = $value;
        }
        $sheet[] = array_map(fn ($value) => [$value, X::LABEL], $total);

        return [$sheet, $this->options($columns, $rows->count())];
    }

    /** @return array{0: array, 1: array} */
    private function visitSheet(Collection $rows, callable $pic, string $subtitle): array
    {
        $columns = [
            ['No', X::CELL, 5], ['Tanggal', X::CELL, 11], ['Username', X::CELL_TEXT, 16], ['Nama Sales', X::CELL, 22], ['PIC', X::CELL, 16],
            ['Kode ODP', X::CELL_TEXT, 20], ['Stasiun ODP', X::CELL, 22], ['Jenis', X::CELL, 10], ['Status', X::CELL, 22],
            ['Jam evidence', X::CELL, 12], ['Jarak ke ODP (m)', X::CELL, 12], ['Koordinat evidence', X::CELL_TEXT, 24], ['Koordinat ODP', X::CELL_TEXT, 24],
            ['Dicatat oleh', X::CELL, 14], ['Foto evidence', X::CELL, 36],
            ['Rumah', X::CELL, 8], ['WO', X::CELL, 7], ['HC', X::CELL, 7], ['Ditolak', X::CELL, 8],
            ['Port terisi', X::CELL, 9], ['Port kosong', X::CELL, 9], ['Port isolir', X::CELL, 9], ['Port dismantle', X::CELL, 10], ['Status port saat evidence', X::CELL_TEXT, 48],
        ];
        $sheet = $this->head('Kunjungan ODP', $subtitle, 'Satu baris untuk satu ODP, dari riwayat absensi (tetap ada walau ODP Track dihapus). Plan: dipilih saat clock-in. Tambahan: ditambah setelah clock-in. Dikunjungi: ada foto dan lokasi di dekat ODP. Status port disalin saat evidence dikirim.', $columns);

        $n = 0;
        foreach ($rows as $a) {
            $tz = Timezone::forProvinsi($a->provinsi);
            foreach ($a->odpVisits as $v) {
                $values = [
                    ++$n, $a->tanggal->format('d/m/Y'), $a->username, $a->nama_sales, $pic($a->username),
                    $v->kode, $v->stasiun, $v->planned ? 'Plan' : 'Tambahan',
                    $v->statusLabel((bool) $a->jam_out),
                    $v->evidence_at && ! $v->manual ? $v->evidence_at->timezone($tz['tz'])->format('H:i').' '.$tz['label'] : null,
                    $v->jarak_m,
                    $v->lat !== null ? $v->lat.', '.$v->lng : null,
                    $v->odp_lat !== null ? $v->odp_lat.', '.$v->odp_lng : null,
                    $v->hasEvidence() ? ($v->manual ? 'Admin (manual)' : 'Sales') : null,
                    $v->foto ? route('attendance.odp-photo', $v) : null,
                    ...array_map(fn (?string $hasil) => $v->hasEvidence() || $v->houses->isNotEmpty()
                        ? ($hasil ? $v->houses->where('hasil', $hasil)->count() : $v->houses->count())
                        : null, [null, ...OdpHouse::HASIL]),
                    ...array_map(fn (string $s) => $v->ports ? ($v->portCounts()[$s] ?? 0) : null, OdpPort::STATUSES),
                    $v->portSummary(),
                ];
                $sheet[] = $this->cells($values, $columns);
            }
        }

        return [$sheet, $this->options($columns, $n)];
    }

    /** @return array{0: array, 1: array} */
    private function houseSheet(Collection $rows, callable $pic, string $subtitle): array
    {
        $columns = [
            ['No', X::CELL, 5], ['Tanggal', X::CELL, 11], ['Username', X::CELL_TEXT, 16], ['Nama Sales', X::CELL, 22], ['PIC', X::CELL, 16],
            ['Kode ODP', X::CELL_TEXT, 20], ['Stasiun ODP', X::CELL, 22], ['Rumah ke', X::CELL, 8], ['Hasil', X::CELL, 9], ['CID', X::CELL_TEXT, 16], ['Jenis penolakan', X::CELL, 15],
            ['Alasan tidak berminat', X::CELL, 36], ['Nama', X::CELL, 22], ['No HP', X::CELL_TEXT, 16], ['Alamat', X::CELL, 40], ['Catatan', X::CELL, 36], ['Visit kembali', X::CELL, 13],
            ['Dicatat', X::CELL, 12],
        ];
        $sheet = $this->head('Rumah', $subtitle, 'Satu baris untuk satu rumah yang dikunjungi di sekitar ODP. WO dan HC disertai CID pelanggan. Prospek: ditolak tetapi masih mungkin berlangganan, kontaknya bisa dihubungi lagi. Tidak berminat: tidak perlu dikunjungi lagi.', $columns);

        $n = 0;
        foreach ($rows as $a) {
            $tz = Timezone::forProvinsi($a->provinsi);
            foreach ($a->odpActive() as $v) {
                foreach ($v->houses->values() as $i => $house) {
                    $values = [
                        ++$n, $a->tanggal->format('d/m/Y'), $a->username, $a->nama_sales, $pic($a->username),
                        $v->kode, $v->stasiun, $i + 1, $house->hasil, $house->cid, $house->tolak,
                        $house->alasan, $house->nama, $house->no_hp, $house->alamat, $house->catatan, $house->tanggal_kembali?->format('d/m/Y'),
                        $house->created_at?->timezone($tz['tz'])->format('H:i').' '.$tz['label'],
                    ];
                    $sheet[] = $this->cells($values, $columns);
                }
            }
        }

        return [$sheet, $this->options($columns, $n)];
    }

    /** @return array{0: array, 1: array} */
    private function missingSheet(Collection $missing, string $subtitle): array
    {
        $columns = [
            ['No', X::CELL, 5], ['Username', X::CELL_TEXT, 16], ['Nama Sales', X::CELL, 22], ['Kontrak', X::CELL, 11], ['PIC', X::CELL, 16],
            ['Stasiun', X::CELL, 22], ['Provinsi', X::CELL, 16], ['Status', X::CELL, 26], ['Keterangan izin', X::CELL, 40],
        ];
        $sheet = $this->head('Belum Clock-In', $subtitle, 'Semua sales yang belum clock-in pada tanggal ini, termasuk yang izin. Tidak mengikuti filter tabel Attendance Harian.', $columns);

        foreach ($missing->values() as $i => $row) {
            $u = $row['user'];
            $leave = $row['leave'];
            $values = [
                $i + 1, $u->username, $u->name, $u->status, $u->pic, $u->stasiun, $u->provinsi,
                match (true) {
                    $leave?->status === 'Approved' => 'Izin disetujui: '.$leave->jenis,
                    $leave !== null => 'Belum clock-in, izin menunggu PIC',
                    default => 'Belum clock-in',
                },
                $leave?->keterangan,
            ];
            $sheet[] = $this->cells($values, $columns);
        }

        return [$sheet, $this->options($columns, $missing->count())];
    }

    private function summarySheet(array $data, callable $pic): array
    {
        $stats = $data['stats'];
        $rows = [
            [['Ringkasan Attendance Harian', X::TITLE]],
            [[$data['date']->translatedFormat('l, d F Y').' · '.$data['scope'], X::NOTE]],
            [['Diunduh '.CarbonImmutable::now('Asia/Jakarta')->translatedFormat('d M Y H:i').' WIB oleh '.$data['by'], X::NOTE]],
            [],
            [['Angka hari ini', X::LABEL]],
        ];
        foreach ([
            'Sales aktif' => $stats['sales'], 'Hadir (sudah clock-in)' => $stats['hadir'], 'Terlambat' => $stats['telat'],
            'Belum clock-in' => $stats['belumIn'], 'Belum clock-out' => $stats['belumOut'], 'Izin disetujui' => $stats['izin'],
        ] as $label => $value) {
            $rows[] = [[$label, X::CELL], [$value, X::CELL]];
        }

        $rows[] = [];
        $rows[] = [['Filter yang dipakai di sheet Absensi dan Kunjungan ODP', X::LABEL]];
        foreach ($data['filters'] ?: ['Tidak ada, semua sales yang clock-in'] as $line) {
            $rows[] = [['· '.$line, X::PLAIN]];
        }

        $rows[] = [];
        $rows[] = [['Per PIC (dari sheet Absensi)', X::LABEL]];
        $rows[] = array_map(fn ($h) => [$h, X::HEADER], ['PIC', 'Hadir', 'Terlambat', 'Belum clock-out', 'Rumah', 'Realisasi WO', 'Realisasi HC', 'Ditolak', 'ODP plan', 'ODP evidence']);
        $groups = $data['rows']->groupBy(fn (Attendance $a) => ($p = trim((string) $pic($a->username))) !== '' ? $p : 'Tanpa PIC')
            ->sortKeys(SORT_NATURAL | SORT_FLAG_CASE);
        foreach ($groups as $name => $members) {
            $rows[] = array_map(fn ($value) => [$value, X::CELL], [
                $name, $members->count(),
                $members->filter(fn (Attendance $a) => strcasecmp((string) $a->status_in, 'Late') === 0)->count(),
                $members->filter(fn (Attendance $a) => $a->jam_in && ! $a->jam_out)->count(),
                $members->sum(fn (Attendance $a) => $a->odpHouses()->count()),
                (int) $members->sum('aktual_wo'), (int) $members->sum('aktual_hc'), (int) $members->sum('aktual_ditolak'),
                $members->sum(fn (Attendance $a) => $a->odpPlan()->count()),
                $members->sum(fn (Attendance $a) => $a->odpDone()->count()),
            ]);
        }

        return $rows;
    }

    /** Judul, keterangan, satu baris kosong, lalu header kolom (baris HEADER_ROW). */
    private function head(string $title, string $subtitle, string $note, array $columns): array
    {
        return [
            [[$title, X::TITLE]],
            [[$subtitle.' · diunduh '.CarbonImmutable::now('Asia/Jakarta')->translatedFormat('d M Y H:i').' WIB', X::NOTE]],
            [[$note, X::NOTE]],
            array_map(fn ($c) => [$c[0], X::HEADER], $columns),
        ];
    }

    private function cells(array $values, array $columns): array
    {
        return array_map(fn ($value, $column) => [$value === '' ? null : $value, $column[1]], $values, $columns);
    }

    private function options(array $columns, int $count): array
    {
        $last = self::HEADER_ROW + max(1, $count);

        return [
            'widths' => array_column($columns, 2),
            'freeze' => self::HEADER_ROW,
            'heights' => [1 => 22, self::HEADER_ROW => 30],
            'filter' => 'A'.self::HEADER_ROW.':'.X::column(count($columns) - 1).$last,
        ];
    }

    private function statusIn(Attendance $a): ?string
    {
        if (! $a->jam_in) {
            return 'Belum clock-in';
        }

        return strcasecmp((string) $a->status_in, 'Late') === 0 ? 'Terlambat' : 'Tepat waktu';
    }

    private function statusOut(Attendance $a): ?string
    {
        if (! $a->jam_in) {
            return null;
        }

        return match (true) {
            ! $a->jam_out => 'Belum clock-out',
            $a->isLateOut() => 'Clock-out susulan',
            default => 'Sudah clock-out',
        };
    }

    private function hm(?string $time): ?string
    {
        return $time ? substr($time, 0, 5) : null;
    }

    private function duration(Attendance $a): ?string
    {
        $text = WhatsAppReport::duration($a);

        return $text === '-' ? null : $text;
    }

    /** Foto di server lewat route STARLITE; foto lama berupa link Google Drive ditulis apa adanya. */
    private function photoUrl(Attendance $a, string $type): ?string
    {
        $path = $type === 'in' ? $a->foto_in : $a->foto_out;
        if (blank($path)) {
            return null;
        }

        return str_starts_with($path, 'http') ? $path : route('attendance.photo', [$a, $type]);
    }
}
