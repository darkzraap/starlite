---
name: STARLITE
description: Presensi dan pemantauan sales lapangan, dibaca cepat oleh admin di laptop dan dipakai sales di HP.
colors:
  sky-action: "#0284c7"
  sky-action-deep: "#0369a1"
  sky-wash: "#f0f9ff"
  sky-edge: "#bae6fd"
  ink: "#0f172a"
  ink-raised: "#1e293b"
  slate-body: "#334155"
  slate-muted: "#64748b"
  slate-faint: "#94a3b8"
  slate-edge-strong: "#cbd5e1"
  slate-edge: "#e2e8f0"
  slate-divider: "#f1f5f9"
  page-ground: "#f8fafc"
  surface: "#ffffff"
  hadir-green: "#047857"
  hadir-wash: "#ecfdf5"
  hadir-edge: "#a7f3d0"
  belum-red: "#be123c"
  belum-wash: "#fff1f2"
  belum-edge: "#fecdd3"
  alert-red: "#e11d48"
  telat-amber: "#b45309"
  telat-wash: "#fffbeb"
  telat-edge: "#fde68a"
  izin-violet: "#6d28d9"
  izin-wash: "#f5f3ff"
  izin-edge: "#ddd6fe"
typography:
  display:
    fontFamily: "Plus Jakarta Sans, -apple-system, BlinkMacSystemFont, sans-serif"
    fontSize: "18px"
    fontWeight: 700
    lineHeight: 1.3
    fontFeature: "tnum"
  title:
    fontFamily: "Plus Jakarta Sans, -apple-system, BlinkMacSystemFont, sans-serif"
    fontSize: "12.5px"
    fontWeight: 700
  body:
    fontFamily: "Plus Jakarta Sans, -apple-system, BlinkMacSystemFont, sans-serif"
    fontSize: "12.5px"
    fontWeight: 400
  table:
    fontFamily: "Plus Jakarta Sans, -apple-system, BlinkMacSystemFont, sans-serif"
    fontSize: "11.5px"
    fontWeight: 400
  label:
    fontFamily: "Plus Jakarta Sans, -apple-system, BlinkMacSystemFont, sans-serif"
    fontSize: "10px"
    fontWeight: 600
    letterSpacing: "0.04em"
  mono:
    fontFamily: "JetBrains Mono, monospace"
    fontSize: "11px"
    fontWeight: 500
    fontFeature: "tnum"
rounded:
  tag: "4px"
  control: "6px"
  nav: "7px"
  note: "8px"
  card: "10px"
  sheet: "14px"
  pill: "999px"
spacing:
  xs: "4px"
  sm: "8px"
  md: "12px"
  lg: "16px"
  page-mobile: "12px"
  page-desktop: "20px"
components:
  button-primary:
    backgroundColor: "{colors.sky-action}"
    textColor: "{colors.surface}"
    rounded: "{rounded.control}"
    padding: "0 10px"
    height: "28px"
  button-primary-hover:
    backgroundColor: "{colors.sky-action-deep}"
  button-secondary:
    backgroundColor: "{colors.surface}"
    textColor: "{colors.slate-body}"
    rounded: "{rounded.control}"
    padding: "0 10px"
    height: "28px"
  button-dark:
    backgroundColor: "{colors.ink}"
    textColor: "{colors.surface}"
    rounded: "{rounded.control}"
    padding: "0 10px"
    height: "28px"
  button-dark-hover:
    backgroundColor: "{colors.ink-raised}"
  input:
    backgroundColor: "{colors.surface}"
    textColor: "{colors.ink}"
    rounded: "{rounded.control}"
    padding: "0 9px"
    height: "30px"
  card:
    backgroundColor: "{colors.surface}"
    rounded: "{rounded.card}"
  nav-item-active:
    backgroundColor: "{colors.sky-wash}"
    textColor: "{colors.sky-action-deep}"
    rounded: "{rounded.nav}"
    padding: "7px 10px"
  badge-hadir:
    backgroundColor: "{colors.hadir-wash}"
    textColor: "{colors.hadir-green}"
    rounded: "{rounded.tag}"
    height: "18px"
  badge-belum:
    backgroundColor: "{colors.belum-wash}"
    textColor: "{colors.belum-red}"
    rounded: "{rounded.tag}"
    height: "18px"
  badge-telat:
    backgroundColor: "{colors.telat-wash}"
    textColor: "{colors.telat-amber}"
    rounded: "{rounded.tag}"
    height: "18px"
  badge-izin:
    backgroundColor: "{colors.izin-wash}"
    textColor: "{colors.izin-violet}"
    rounded: "{rounded.tag}"
    height: "18px"
  pill-filter-active:
    backgroundColor: "{colors.ink}"
    textColor: "{colors.surface}"
    rounded: "{rounded.pill}"
    padding: "4px 10px"
  sales-action-in:
    backgroundColor: "{colors.sky-action}"
    textColor: "{colors.surface}"
    height: "44px"
  sales-action-out:
    backgroundColor: "{colors.ink}"
    textColor: "{colors.surface}"
    height: "44px"
---

# Design System: STARLITE

## Overview

**Creative North Star: "Papan Kendali Lapangan"**

STARLITE adalah papan kendali untuk tim sales yang bekerja di stasiun dan wilayah. Admin dan PIC membukanya di laptop untuk memantau puluhan orang sekaligus; sales membukanya di HP untuk clock-in, clock-out, dan mengajukan izin. Setiap layar harus bisa dipindai dalam beberapa detik: siapa sudah hadir, siapa belum, siapa terlambat, siapa izin. Informasi selalu didahulukan, hiasan tidak punya tempat.

Kepadatannya disengaja. Teks kecil (10–12.5px), baris tabel rapat, dan angka rata kolom membuat satu layar memuat banyak baris tanpa menggulir. Permukaannya datar: kedalaman dibentuk oleh garis tepi tipis dan latar putih di atas abu sangat muda, bukan oleh bayangan. Satu warna aksen (biru langit) menandai aksi dan posisi aktif; sisanya warna status yang artinya tetap.

Yang ditolak secara tegas: gradasi dan efek glow, sudut yang terlalu bulat atau kartu di dalam kartu, emoji dan ikon hiasan, serta tata letak longgar yang memboroskan ruang.

**Key Characteristics:**
- Rapat dan cepat dipindai; satu layar memuat banyak baris.
- Datar: garis tepi 1px, tanpa bayangan dekoratif.
- Satu warna aksen (biru langit) plus lima warna status dengan arti tetap.
- Angka selalu rata kolom (tabular).
- Dua konteks: laptop padat untuk admin/PIC, HP dengan tombol besar untuk sales.

## Colors

Netral abu kebiruan yang tenang, satu aksen biru langit, dan warna status yang hanya dipakai untuk artinya masing-masing.

### Primary
- **Biru Langit Aksi** (sky-action): tombol utama, tombol Clock-In, tab dan item navigasi aktif, cincin fokus input, tautan aksi. Varian **Biru Langit Dalam** (sky-action-deep) untuk hover dan teks di atas latar biru pucat. **Biru Pucat** (sky-wash) dan **Tepi Biru** (sky-edge) untuk latar item aktif, catatan informasi, dan badge biru.

### Secondary
Warna status. Masing-masing punya tinta, latar pucat, dan tepi, dan dipakai sebagai satu set.
- **Hijau Hadir** (hadir-green, hadir-wash, hadir-edge): hadir, tepat waktu, lengkap, disetujui, capai target.
- **Merah Belum** (belum-red, belum-wash, belum-edge): belum clock-in, belum clock-out, ditolak, tidak capai, aksi hapus. **Merah Peringatan** (alert-red) untuk titik notifikasi dan tombol konfirmasi hapus.
- **Kuning Terlambat** (telat-amber, telat-wash, telat-edge): terlambat, peringatan, data yang perlu dicek.
- **Ungu Izin** (izin-violet, izin-wash, izin-edge): segala hal tentang izin dan cuti.

### Neutral
- **Tinta** (ink): judul, angka utama, tombol gelap (Clock-Out, filter aktif, tombol Menu mobile). **Tinta Terangkat** (ink-raised) untuk hover-nya.
- **Abu Isi** (slate-body): teks isi dan label form.
- **Abu Redup** (slate-muted): sub-judul, label statistik, teks bantuan.
- **Abu Samar** (slate-faint): keterangan tambahan, placeholder, ikon pasif.
- **Tepi Tegas** (slate-edge-strong): tepi input, handle bottom sheet.
- **Tepi** (slate-edge): tepi kartu, tombol sekunder, tabel.
- **Garis Pemisah** (slate-divider): garis bawah kepala kartu, pemisah baris.
- **Dasar Halaman** (page-ground): latar seluruh aplikasi.
- **Permukaan** (surface): kartu, tabel, modal, bar navigasi.

### Named Rules
**The Satu Arti Rule.** Setiap warna status hanya berarti satu hal. Hijau tidak pernah dipakai sebagai hiasan, merah tidak pernah dipakai untuk aksen, ungu selalu berarti izin. Warna baru tidak boleh mengambil arti yang sudah dipegang warna lain.

**The Satu Aksen Rule.** Biru langit adalah satu-satunya warna aksi. Tombol, tab aktif, dan fokus memakai biru langit atau tinta; jangan memperkenalkan aksen kedua.

## Typography

**Body Font:** Plus Jakarta Sans (with -apple-system, BlinkMacSystemFont, sans-serif)
**Label/Mono Font:** JetBrains Mono, untuk username, ID, koordinat, dan kode.

**Character:** Satu keluarga sans yang bersih dan sedikit hangat untuk semua teks, ditemani mono untuk data teknis. Hierarki dibangun lewat ketebalan dan warna, bukan ukuran besar.

### Hierarchy
- **Display** (700, 18px, 1.3, angka tabular): angka KPI dan statistik di kartu ringkasan.
- **Title** (700, 12.5px): judul kartu dan bagian.
- **Body** (400–600, 12.5px): teks isi aplikasi.
- **Table** (400–600, 11.5px): sel tabel dan daftar.
- **Label** (600, 10px, 0.04em, huruf kapital): label statistik dan kepala kolom tabel.
- **Mono** (500, 11px, tabular): username, ID absen, koordinat, CID.

### Named Rules
**The Angka Lurus Rule.** Setiap angka yang dibandingkan antarbaris (jam, jumlah, persen, rupiah, HC) memakai angka tabular agar kolomnya lurus.

**The Bobot Bukan Ukuran Rule.** Penekanan dibuat dengan ketebalan dan warna. Jangan membesarkan huruf untuk menonjolkan sesuatu di layar admin; ukuran terbesar di dalam aplikasi adalah angka KPI.

## Layout

Kerangka aplikasi: sidebar kiri selebar 240px (admin dan PIC) dan kolom konten selebar maksimum 1600px. Padding halaman 12px di HP dan sekitar 16–20px di desktop. Jarak antarbagian 12px.

Desktop (≥768px): sidebar tetap di kiri dan bisa disembunyikan; breadcrumb tampil di header. Tabel memakai kepala lengket dan baris filter, dengan tinggi area tabel mengikuti layar.

HP (<768px): sidebar berubah menjadi bottom sheet yang naik dari bawah. Bar navigasi bawah berisi lima slot dengan tombol Menu bulat di tengah, dan konten diberi ruang 76px di bawah supaya tidak tertutup bar. Tombol yang sudah ada di bar bawah disembunyikan dari header.

Tampilan sales adalah satu kolom dengan tombol aksi besar (tinggi minimum 44px) agar mudah ditekan di lapangan.

### Named Rules
**The Satu Layar Rule.** Utamakan baris data sebanyak mungkin di satu layar. Jarak tambahan harus membeli keterbacaan, bukan sekadar kesan lega.

## Elevation & Depth

Sistem ini datar. Kedalaman dibentuk oleh tumpukan nada: kartu putih di atas dasar halaman abu sangat muda, dibatasi garis tepi 1px. Bayangan dekoratif dimatikan secara global di dalam aplikasi. Pengecualian: lapisan yang benar-benar melayang di atas konten, yaitu modal, bottom sheet, dan dialog, serta cincin fokus input (3px biru langit transparan).

### Named Rules
**The Tepi Bukan Bayangan Rule.** Permukaan datar saat diam. Pemisahan dibuat dengan garis tepi, bukan bayangan atau glow.

## Shapes

Sudut membulat kecil dan seragam: tag dan badge 4px, tombol dan input 6px, item navigasi 7px, catatan 8px, kartu 10px, bottom sheet 14px di sudut atas. Bentuk pil (999px) hanya untuk filter, chip, titik notifikasi, dan tombol Menu bulat. Semua garis tepi 1px.

### Named Rules
**The Sudut Hemat Rule.** Tidak ada sudut di atas 10px untuk permukaan di dalam halaman, dan tidak ada kartu di dalam kartu.

## Components

### Buttons
Ringkas dan tegas.
- **Shape:** sudut kecil (6px), tinggi 28px, teks 11.5px tebal 600.
- **Primary:** biru langit dengan teks putih, untuk satu aksi utama per area.
- **Secondary:** putih dengan tepi abu dan teks abu isi, untuk aksi pendamping.
- **Dark:** tinta dengan teks putih, untuk aksi kuat yang bukan aksi utama.
- **Hover / Focus:** perubahan warna latar dan tepi dalam 120ms, tanpa geser atau bayangan. Disabled memakai opasitas 50%.
- **Aksi Sales:** Clock-In biru langit dan Clock-Out tinta, setinggi minimum 44px, warna datar tanpa gradasi.

### Chips
- **Filter pill:** putih bertepi abu, aktif menjadi tinta dengan teks putih.
- **Chip pilihan cepat:** kecil (10.5px) bertepi abu; hover memberi tepi dan teks biru langit.

### Badges / Tags
Penanda status satu baris setinggi 18px, sudut 4px, teks 10.5px tebal 600. Selalu memakai satu set warna status (tinta, latar pucat, tepi), dan tidak pernah turun baris.

### Cards / Containers
- **Corner Style:** 10px.
- **Background:** putih di atas dasar halaman.
- **Shadow Strategy:** tanpa bayangan (lihat Elevation & Depth).
- **Border:** 1px abu tepi; kepala kartu dipisah garis tipis.
- **Internal Padding:** kepala 9px × 12px, isi sekitar 12px.

### Inputs / Fields
- **Style:** putih, tepi abu tegas 1px, sudut 6px, tinggi 30px, teks 12px.
- **Focus:** tepi berubah biru langit dengan cincin 3px biru transparan.
- **Label:** 11px tebal 600 di atas field; teks bantuan 10.5px abu redup di bawahnya.

### Navigation
- **Sidebar:** item 12px dengan ikon 16px, sudut 7px. Hover dan item aktif sama-sama berupa pil biru langit penuh dengan teks dan ikon putih (aktif ditebalkan). Badge hitungan di sisi kanan item berubah putih di atas latar biru.
- **Bar bawah (HP):** lima slot berlabel 10px dengan ikon 15px; aktif berwarna biru langit; titik notifikasi merah. Tombol Menu di tengah berupa lingkaran tinta 48px, berubah biru langit saat terbuka.

### Tabel Data
Komponen terpenting. Kepala kolom lengket setinggi 32px dengan label kapital 10px, baris filter di bawahnya, sel 11.5px dengan padding 8px × 12px, dan hover baris yang halus. Angka rata kolom; status ditulis sebagai badge.

### Kartu Statistik
Label kapital 10px abu redup, angka 18px tebal 700 dengan angka tabular, lalu sub-keterangan 10px abu samar yang dipotong satu baris.

## Do's and Don'ts

### Do:
- **Do** memakai biru langit (#0284c7) hanya untuk aksi utama, posisi aktif, dan fokus.
- **Do** memakai warna status sesuai artinya: hijau hadir, merah belum, kuning terlambat, ungu izin.
- **Do** memisahkan permukaan dengan garis tepi 1px (#e2e8f0) di atas dasar #f8fafc.
- **Do** memakai angka tabular untuk jam, jumlah, persen, rupiah, dan HC.
- **Do** menjaga tombol aksi sales setinggi minimum 44px.
- **Do** memakai komponen `ui-*` yang sudah ada (ui-card, ui-btn, ui-input, ui-badge, ui-tag) sebelum membuat gaya baru.

### Don't:
- **Don't** memakai gradasi, glow, atau bayangan berwarna.
- **Don't** memakai sudut di atas 10px pada permukaan halaman, dan jangan menaruh kartu di dalam kartu.
- **Don't** menambahkan emoji, ikon hiasan di atas setiap judul, atau label promosi.
- **Don't** membesarkan jarak atau ukuran huruf sampai tabel kehilangan baris per layar.
- **Don't** memperkenalkan warna aksen kedua, atau memakai warna status sebagai hiasan.
