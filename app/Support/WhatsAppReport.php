<?php

namespace App\Support;

use App\Models\Attendance;
use App\Models\LeaveRequest;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Teks laporan yang disalin ke WhatsApp, dikelompokkan per PIC (generateTodayLogsWA dan generateBelumAbsenWA
 * di AdminScript.html). Memakai *tebal* WhatsApp dan garis pemisah biasa, tanpa emoji.
 */
final class WhatsAppReport
{
    private const RULE = '--------------------';

    /**
     * @param  Collection<int, Attendance>  $rows
     * @param  array<string, string>  $picByUsername  username huruf kecil => PIC
     */
    public static function attendance(Collection $rows, array $picByUsername, CarbonImmutable $date): string
    {
        $out = $rows->filter(fn (Attendance $a) => (bool) $a->jam_out)->count();
        $late = $rows->filter(fn (Attendance $a) => $a->isLateOut())->count();
        $text = self::header('LAPORAN ATTENDANCE HARIAN', $date)
            ."*RINGKASAN KEHADIRAN*\n"
            ."- Clock-in: *{$rows->count()} sales*\n"
            .'- Tepat waktu: *'.$rows->where('status_in', 'On Time')->count()."*\n"
            .'- Terlambat: *'.$rows->where('status_in', 'Late')->count()."*\n"
            ."- Clock-out: *{$out}*".($late ? " ({$late} susulan)" : '')."\n"
            .'- Belum clock-out: *'.($rows->count() - $out)."*\n"
            .'- Rumah: *'.$rows->sum(fn (Attendance $a) => $a->odpHouses()->count()).'* | WO: *'.(int) $rows->sum('aktual_wo')
            .'* | HC: *'.(int) $rows->sum('aktual_hc').'* | Ditolak: *'.(int) $rows->sum('aktual_ditolak')."*\n"
            .self::RULE."\n\n";

        if ($rows->isEmpty()) {
            return $text."Belum ada sales yang clock-in pada tanggal ini.\n";
        }

        $groups = self::groupByPic($rows, fn (Attendance $a) => $picByUsername[strtolower($a->username)] ?? '');
        foreach ($groups as $pic => $members) {
            $text .= "PIC {$pic}\n\n";
            foreach ($members->values() as $i => $a) {
                $val = fn ($v) => ($v === null || $v === '') ? '-' : $v;
                $houses = $a->houseCounts();
                $text .= ($i + 1).". *{$a->nama_sales}* (".($a->status_sales ?: 'Sales').' | '.($a->provinsi ?: '-').")\n"
                    .'   Stasiun   : '.($a->stasiun_in ?: $a->stasiun ?: '-')."\n"
                    .'   Wilayah   : '.$val($a->visit_kemana_in)."\n"
                    .'   Clock-in  : '.self::hm($a->jam_in).' - '.match ($a->status_in) {
                        'On Time' => 'Tepat waktu', 'Late' => 'Terlambat', default => '-'
                    }."\n"
                    .'   Clock-out : '.self::hm($a->jam_out).' - '.match (true) {
                        ! $a->jam_out => 'Belum clock-out',
                        $a->isLateOut() => 'Clock-out susulan '.$a->late_out_at?->timezone(Timezone::forProvinsi($a->provinsi)['tz'])->translatedFormat('j M'),
                        default => 'Sudah clock-out',
                    }."\n"
                    .'   Durasi    : '.self::duration($a)."\n"
                    ."   WO : target *{$val($a->target_visit)}* | realisasi *{$val($a->aktual_wo)}*\n"
                    ."   HC : target *{$val($a->target_closing_hc)}* | realisasi *{$val($a->aktual_hc)}*\n"
                    .($houses['rumah'] ? "   Rumah : *{$houses['rumah']}* | ditolak *{$houses['ditolak']}* ({$houses['prospek']} prospek)\n" : '')
                    .'   ODP : plan *'.$a->odpPlan()->count().'* | evidence *'.$a->odpDone()->count().'*'
                    .($a->odp_skip_reason ? ' | tidak berkunjung: '.$a->odp_skip_reason : '')."\n\n";
            }
        }

        return rtrim($text)."\n";
    }

    /**
     * @param  Collection<int, array{user: User, leave: ?LeaveRequest}>  $missing
     */
    public static function missing(Collection $missing, CarbonImmutable $date): string
    {
        $izin = $missing->filter(fn ($m) => $m['leave']?->status === 'Approved');
        $belum = $missing->reject(fn ($m) => $m['leave']?->status === 'Approved');

        $text = self::header('DAFTAR SALES BELUM CLOCK-IN', $date)."Total belum clock-in: *{$belum->count()} sales*\n".self::RULE."\n\n";

        if ($belum->isEmpty()) {
            $text .= "Seluruh sales sudah clock-in pada tanggal ini.\n";
        }
        foreach (self::groupByPic($belum, fn ($m) => $m['user']->pic) as $pic => $members) {
            $text .= "PIC {$pic}\n\n";
            foreach ($members->values() as $i => $m) {
                $text .= ($i + 1).". {$m['user']->name} - ".($m['user']->stasiun ?: '-').($m['leave'] ? ' (izin menunggu PIC)' : '')."\n";
            }
            $text .= "\n";
        }

        if ($izin->isNotEmpty()) {
            $text .= self::RULE."\n*SEDANG IZIN (DISETUJUI): {$izin->count()} sales*\n\n";
            foreach ($izin->values() as $i => $m) {
                $text .= ($i + 1).". {$m['user']->name} - {$m['leave']->jenis} (PIC ".($m['user']->pic ?: '-').")\n";
            }
        }

        return rtrim($text)."\n";
    }

    /**
     * Ringkasan semua PIC dalam satu teks: total di atas, lalu satu blok per PIC.
     *
     * @param  Collection<int, array<string, mixed>>  $pics  elemen PicStatsService::forDate()
     */
    public static function picStats(Collection $pics, CarbonImmutable $date): string
    {
        $month = GajiCalculator::MONTHS[$date->month - 1].' '.$date->year;
        $total = $pics->sum('total');
        $hadir = $pics->sum('hadir');
        $rate = $total ? (int) round($hadir / $total * 100) : 0;

        $text = self::header('STATISTIK KEHADIRAN PER PIC', $date)
            ."*TOTAL {$pics->count()} PIC*\n"
            ."- Sales: *{$total}* | Hadir: *{$hadir}* ({$rate}%) | Izin: *{$pics->sum('izin')}* | Belum clock-in: *{$pics->sum('belum')}*\n"
            ."- Tepat waktu: *{$pics->sum('tepat')}* | Terlambat: *{$pics->sum('telat')}* | Sudah clock-out: *{$pics->sum('pulang')}*\n"
            ."- HC hari ini: *{$pics->sum('hc_hari')}* | HC {$month}: *{$pics->sum('hc_bulan')}*\n"
            .'- Total gaji (berjalan): *'.GajiCalculator::rupiah($pics->sum('gaji'))."*\n"
            .self::RULE."\n\n";

        foreach ($pics->values() as $i => $p) {
            $text .= ($i + 1).". *PIC {$p['pic']}* - hadir {$p['hadir']}/{$p['total']} ({$p['rate']}%)\n"
                ."   Izin: {$p['izin']} | Belum clock-in: {$p['belum']} | Terlambat: {$p['telat']} | Clock-out: {$p['pulang']}\n"
                ."   HC hari ini: {$p['hc_hari']} | HC bulan: {$p['hc_bulan']} | Gaji: ".GajiCalculator::rupiah($p['gaji'])."\n\n";
        }

        return rtrim($text)."\n";
    }

    /**
     * Detail satu PIC: ringkasan kehadiran dan baris per sales (hari ini, bulan, target, gaji).
     *
     * @param  array<string, mixed>  $pic  satu elemen dari PicStatsService::forDate()
     */
    public static function picDetail(array $pic, CarbonImmutable $date): string
    {
        $month = GajiCalculator::MONTHS[$date->month - 1].' '.$date->year;
        $text = self::header('STATISTIK PIC '.mb_strtoupper($pic['pic']), $date)
            .'*KEHADIRAN*
'
            .'- Total sales: *'.$pic['total'].'* | Hadir: *'.$pic['hadir'].'* | Izin: *'.$pic['izin'].'* | Belum: *'.$pic['belum'].'* ('.$pic['rate'].'%)
'
            .'- Tepat waktu: *'.$pic['tepat'].'* | Terlambat: *'.$pic['telat'].'* | Sudah clock-out: *'.$pic['pulang'].'*
'
            .'- HC hari ini: *'.$pic['hc_hari'].'* | HC '.$month.': *'.$pic['hc_bulan'].'*
'
            .'- Total gaji (berjalan): *'.GajiCalculator::rupiah($pic['gaji']).'*
'
            .self::RULE.'

*SALES*
';

        foreach ($pic['members'] as $i => $m) {
            $text .= ($i + 1).". *{$m['nama']}*
";
            $text .= $m['belum_bergabung']
                ? "   Hari ini: {$m['hc_hari']} HC | Belum bergabung pada bulan ini
"
                : "   Hari ini: {$m['hc_hari']} HC | Bulan: {$m['hc_bulan']}/{$m['target']} HC".($m['tier'] ? " (Tier {$m['tier']})" : '')
                    .' | Gaji: '.GajiCalculator::rupiah($m['total']).'
';
        }

        return rtrim($text).'
';
    }

    private static function header(string $title, CarbonImmutable $date): string
    {
        return "*{$title}*\n*Starlite Presensi & Operasional*\n"
            .'Tanggal: '.$date->day.' '.GajiCalculator::MONTHS[$date->month - 1].' '.$date->year."\n"
            .'Update: '.CarbonImmutable::now('Asia/Jakarta')->format('H:i')." WIB\n".self::RULE."\n";
    }

    /** Kelompok per PIC (urut nama, "Tanpa PIC" terakhir). */
    private static function groupByPic(Collection $items, callable $picOf): Collection
    {
        return $items
            ->groupBy(fn ($item) => ($pic = trim((string) $picOf($item))) !== '' && $pic !== '-' ? $pic : 'Tanpa PIC')
            ->sortBy(fn ($_, $pic) => [$pic === 'Tanpa PIC' ? 1 : 0, strtolower($pic)]);
    }

    private static function hm(?string $time): string
    {
        return $time ? substr($time, 0, 5) : '--:--';
    }

    /** Lama kerja dari clock-in sampai clock-out, mis. "8 jam 15 menit". */
    /** Clock-out susulan terjadi di hari berikutnya, jadi tidak punya durasi kerja. */
    public static function duration(Attendance $a): string
    {
        if (! $a->jam_in || ! $a->jam_out || $a->isLateOut()) {
            return '-';
        }
        $minutes = (strtotime($a->jam_out) - strtotime($a->jam_in)) / 60;

        return $minutes > 0 ? intdiv((int) $minutes, 60).' jam '.((int) $minutes % 60).' menit' : '-';
    }
}
