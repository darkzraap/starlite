<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu rumah yang dikunjungi sales di sekitar ODP, dengan hasilnya: WO, HC, atau Ditolak.
 * WO dan HC wajib mencatat CID (Customer ID) pelanggannya.
 * Ditolak dibagi dua: Tidak berminat (cukup alasan) dan Prospek (bisa dikunjungi lagi, kontak dan tanggal visit kembali dicatat).
 * Posisi GPS sales disimpan saat rumah dicatat (tidak berubah saat hasilnya diubah), beserta jaraknya ke ODP.
 */
#[Fillable(['attendance_odp_id', 'hasil', 'tolak', 'cid', 'alasan', 'nama', 'no_hp', 'alamat', 'catatan', 'tanggal_kembali', 'lat', 'lng', 'akurasi_m', 'jarak_m'])]
class OdpHouse extends Model
{
    public const WO = 'WO';

    public const HC = 'HC';

    public const DITOLAK = 'Ditolak';

    /** @var list<string> */
    public const HASIL = [self::WO, self::HC, self::DITOLAK];

    /** Hasil yang wajib disertai CID pelanggan. @var list<string> */
    public const WITH_CID = [self::WO, self::HC];

    public const TIDAK_BERMINAT = 'Tidak berminat';

    public const PROSPEK = 'Prospek';

    /** @var list<string> */
    public const TOLAK = [self::TIDAK_BERMINAT, self::PROSPEK];

    protected function casts(): array
    {
        return ['tanggal_kembali' => 'date', 'lat' => 'float', 'lng' => 'float', 'akurasi_m' => 'integer', 'jarak_m' => 'integer'];
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(AttendanceOdp::class, 'attendance_odp_id');
    }

    /** Mis. "HC", atau "Ditolak · Prospek". */
    public function label(): string
    {
        return $this->hasil === self::DITOLAK && $this->tolak ? self::DITOLAK.' · '.$this->tolak : $this->hasil;
    }

    /** Tautan chat WhatsApp ke no HP prospek. Nomor 08xx dibaca sebagai nomor Indonesia (628xx). */
    public function whatsappUrl(): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $this->no_hp);
        if ($digits === '') {
            return null;
        }

        return 'https://wa.me/'.(str_starts_with($digits, '0') ? '62'.substr($digits, 1) : $digits);
    }

    /** Keterangan satu baris: CID untuk WO dan HC, alasan tidak berminat, atau kontak prospek. */
    public function detail(): ?string
    {
        if (in_array($this->hasil, self::WITH_CID, true)) {
            return $this->cid ? 'CID '.$this->cid : null;
        }

        return match ($this->tolak) {
            self::TIDAK_BERMINAT => $this->alasan,
            self::PROSPEK => collect([$this->nama, $this->no_hp, $this->alamat, $this->tanggal_kembali ? 'kembali '.$this->tanggal_kembali->translatedFormat('d M Y') : null])->filter()->implode(' · ') ?: null,
            default => null,
        };
    }
}
