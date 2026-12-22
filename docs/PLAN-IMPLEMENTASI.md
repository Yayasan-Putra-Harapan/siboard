# Implementation Plan — SiBoard (Sistem Informasi Asrama) + Modul Presensi Geolocation

Pemilik modul presensi: **Nabil (Paket H)**. Disusun 24 November 2026.
**Revisi arsitektur (25 November 2026, kesepakatan stakeholder & tim):** mengikuti pola Master Data, SiBoard
menjadi **satu aplikasi Laravel + Inertia + React** (antarmuka web, sesi login) yang juga menyediakan REST API
`/api/v1` untuk aplikasi mobile, Parent App, dan sistem lain. Logika bisnis ada di `app/Services` dan dipakai
bersama controller Web & API. Data induk (siswa, guru, karyawan, bangunan) diambil dari Master Data ke tabel
cermin. Layanan ML tetap aplikasi terpisah. (Revisi 24 November, yaitu SPA + API terpisah, dibatalkan.)
Dasar: proposal TA "Sistem Deteksi Anomali Presensi Guru, Karyawan, dan Siswa Berbasis Geolocation
Menggunakan Algoritma Isolation Forest" dan dokumen analisis gap pembagian paket TA.

Isi:

1. Keputusan teknis & struktur repo
2. Arsitektur, peran, dan batas dengan paket lain
3. Boarding secara keseluruhan (modul, skema, halaman)
4. **Modul Presensi (detail)**
5. Urutan pengerjaan per sprint
6. Risiko & hal di proposal yang perlu direvisi
7. Hal yang perlu dikonfirmasi

---

## 1. Keputusan teknis & struktur repo

| Lapisan | Pilihan | Catatan |
|---|---|---|
| Backend | PHP 8.3, Laravel `^13.17` | Pakai constraint `^`, bukan versi persis, supaya dapat patch keamanan seri 13.x |
| Antarmuka web | Laravel + Inertia 3 + React (pola sama dengan Master Data) | Satu aplikasi; halaman di `resources/js/Pages`, sesi login |
| API | REST JSON `/api/v1`, Laravel API Resource | Untuk aplikasi mobile, Parent App, dan paket lain. Logika sama dengan web (`app/Services`) |
| Frontend | React 19.2 + TypeScript (Vite 8 + laravel-vite-plugin), Ziggy, shadcn/ui, Tailwind 4 | Di-build bersama aplikasi Laravel (`public/build`), tidak di-hosting terpisah |
| Tabel data | shadcn data-table (`@tanstack/react-table`) | Rekap, daftar anomali, daftar pengguna |
| Grafik | shadcn chart (Recharts) | Scatter fitur, tren kehadiran |
| Peta | `leaflet` + `react-leaflet`, tile OpenStreetMap | Peta presensi & editor poligon gedung |
| Autentikasi | Sesi Laravel (web) + Sanctum token per perangkat (API) | Web: portal SSO yayasan (OIDC, sejak 2026-12-22) atau form yang diperiksa ke `/auth/login` Master Data. API: form saja. Detail: README bagian "Login SSO" |
| Basis data | MySQL 8.4 (Laragon) | DB `siboard`, timezone aplikasi `Asia/Jakarta` |
| Layanan ML | Python 3.13, FastAPI, scikit-learn, pandas, numpy, joblib | Folder `TA/ml-service/`, terpisah dari Laravel |
| Penjadwal | Laravel Scheduler | Batch deteksi tiap Senin 00.01 |
| Pengujian | PHPUnit, PHPStan level 7, pytest; frontend: tsc + oxlint | Skenario P01–P05, D01–D05, R01–R03 |

Struktur repo:

```
TA/
├─ master-data/          # Master Data yayasan (Paunudra)
├─ boarding/             # aplikasi SiBoard: Laravel 13 + Inertia + React (web) dan REST API /api/v1
│  └─ docs/PLAN-IMPLEMENTASI.md   (dokumen ini)
└─ ml-service/           # FastAPI + scikit-learn (inference engine + skrip data sintetis & pelatihan)
```

Struktur di dalam `boarding/` (konvensi Laravel biasa, tanpa folder domain yang rumit):

```
app/
  Enums/            Role, KategoriPresensi, StatusPresensi, LabelAnomali, StatusTinjauan, JenisGedung, ...
  Models/           User, Gedung, Kamar, PenghuniKamar, SesiPresensi, Presensi, DeteksiAnomali,
                    IndikasiTitipAbsen, RiwayatDeteksi, HariLibur, Izin, Pelanggaran, ...
  Http/Controllers/
    Presensi/       PresensiController, RiwayatController, SesiController, RekapController,
                    AnomaliController, TitipAbsenController, TinjauanController, RiwayatDeteksiController
    Master/         PenggunaController, GedungController, AreaGedungController
    Asrama/         KamarController, IzinController, PelanggaranController, KunjunganController, ...
  Http/Requests/    StorePresensiRequest, SimpanAreaGedungRequest, ...
  Services/Presensi/ Geo, PresensiService, JadwalSesi, RekapKehadiran, Minggu,
                    AnomaliClient, DeteksiMingguan, TitipAbsenDetector
  Console/Commands/ DeteksiAnomaliMingguan, EksporDatasetPresensi
  Http/Resources/   PresensiResource, SesiPresensiResource, DeteksiAnomaliResource, ...
routes/web.php      # halaman Inertia (sesi)
routes/api.php      # REST API /api/v1 (token); controller tipis, logika di app/Services
```

Struktur di dalam `boarding/resources/js/` (nama halaman = nama komponen Inertia):

```
  Pages/Presensi/   Index, Riwayat, Sesi, Rekap, Anomali/Index, Anomali/Show,
                    TitipAbsen/Index, TitipAbsen/Show, Deteksi/Riwayat, Model
  Pages/Master/     Pengguna, Gedung/Index, Gedung/Area
  Pages/Asrama/     Kamar, Izin, Pelanggaran, Kunjungan, Kesehatan, Pengumuman, Siswa
  Components/presensi/  peta-presensi, kartu-sesi, badge-status, scatter-fitur, form-tinjauan
  lib/geo.ts        # ray casting versi TS, HANYA untuk umpan balik di layar
  lib/endpoint.ts   # aksi tulis (route Ziggy); data halaman datang dari props Inertia
```

---

## 2. Arsitektur, peran, dan batas dengan paket lain

### 2.1 Gambaran umum

```
 HP / laptop (browser)                         Laravel 13 (boarding/)                    MySQL 8.4
 ─────────────────────                         ─────────────────────────                 ─────────
 Halaman React ── Inertia (sesi) ────────────▶ Controller Web ─┐
 (klien lain: app mobile, paket lain) ─ JSON ▶ Controller API ─┴▶ Service ─▶ Eloquent ─▶ tabel
   navigator.geolocation (lat, lng, akurasi)     • validasi sesi & jam
                                                 • ray casting poligon (sebelum simpan)
                                                 • status tepat waktu / terlambat

                         Scheduler: Senin 00.01 ─▶ DeteksiAnomaliMingguan
                                                  1. ambil presensi Senin–Minggu lalu
                                                  2. POST JSON ──────────────▶ FastAPI (ml-service/)
                                                                                • feature engineering
                                                                                • isolation forest (model .joblib)
                                                  3. simpan skor & label ◀──── • skor + label per pengguna
                                                  4. TitipAbsenDetector (rule-based, di Laravel)
                                                  5. catat riwayat_deteksi
```

Prinsip:

- **Presensi tidak pernah diblokir oleh model.** Model hanya berjalan di batch mingguan (Batasan f).
- **FastAPI tidak menyentuh MySQL.** Semua data dikirim Laravel lewat request (Sub-bab 3.4.7).
- **Satu fungsi feature engineering** dipakai `train.py` dan FastAPI, jadi rumus pelatihan = rumus inferensi.

### 2.2 Peran & hak akses

`role` (hak akses) dipisah dari `kategori` (kategori presensi). Sejak 5 Desember 2026 `kategori` hanya
terisi `siswa` untuk siswa asrama; musyrif, guru, dan karyawan presensi di aplikasi Presensi Pegawai.

| Menu | admin | pengelola | musyrif | guru | karyawan | siswa |
|---|:-:|:-:|:-:|:-:|:-:|:-:|
| Presensi saya + riwayat | ✓* | ✓* | ✓ | ✓ | ✓ | ✓ |
| Sesi presensi, hari libur | ✓ | ✓ | | | | |
| Gedung & area (poligon) | ✓ | ✓ | | | | |
| Rekap kehadiran | ✓ | ✓ | ✓ (siswa binaan) | | | |
| Deteksi anomali, titip absen, tinjauan | ✓ | ✓ | | | | |
| Riwayat batch & info model | ✓ | | | | | |
| Master pengguna | ✓ | | | | | |
| Kamar & penghuni | ✓ | ✓ | lihat | | | |
| Izin | ✓ | ✓ | ✓ (proses) | | | ✓ (ajukan) |
| Pelanggaran & pembinaan, kunjungan, kesehatan | ✓ | ✓ | ✓ | | | lihat milik sendiri |
| Pengumuman | ✓ | ✓ | ✓ | lihat | lihat | lihat |

\* hanya bila akun tersebut punya `kategori`.

Implementasi: enum `Role` di kolom `users.role`, middleware `role:admin,pengelola` untuk grup route, Policy
untuk aturan per baris (mis. musyrif hanya melihat siswa di gedung binaannya). `GET /api/v1/auth/me` mengirim
data akun (id, nama, role, kategori) dan `can` (daftar menu yang boleh tampil) untuk sidebar; frontend hanya
memakai `can` untuk menyembunyikan menu, backend tetap memeriksa setiap request.

### 2.3 Batas dengan paket lain (dari analisis gap)

| Paket | Hubungan | Keputusan untuk sekarang |
|---|---|---|
| A — Core Platform / Master Data (MDM): master data, login, role | Sumber data siswa/guru/pegawai, bangunan & login | **Sudah tersambung.** `users` & `gedung` jadi tabel cermin baca-saja (`master_user_id`, `master_bangunan_id`) yang diisi `php artisan master:sinkron` (terjadwal + tombol). Login akun Master Data diteruskan ke `/auth/login` MDM, SiBoard menerbitkan token Sanctum sendiri. Sejak 2026-12-22 antarmuka web juga bisa masuk lewat portal SSO yayasan (`sub` = `master_user_id`). Detail: README `boarding/` bagian "Integrasi Master Data" & "Login SSO" |
| K2 — Siboard (Athaya) | Gap no. 3: "presensi boarding" muncul di H dan K2 | Usulan: **H memiliki seluruh data presensi** (termasuk siswa asrama), K2 memiliki operasional asrama lain. K2 membaca presensi lewat service/endpoint. **Konfirmasi ke dosen & Athaya** |
| G — SDM (Edwy), F — Keuangan (Dimas) | Butuh rekap kehadiran guru/karyawan untuk kinerja & gaji | Sediakan ekspor CSV rekap per periode, endpoint JSON menyusul setelah API gateway siap |
| M — Parent App (Ariza) | Orang tua melihat kehadiran & izin anak | Endpoint baca-saja menyusul, di luar scope TA |

---

## 3. Boarding secara keseluruhan

Kalau modul asrama non-presensi dikerjakan Athaya (K2), bagian ini cukup jadi **skeleton + kontrak tabel**
supaya presensi bisa membaca `gedung`, `penghuni_kamar`, dan `izin`. Kalau Nabil yang membangun semuanya,
ikuti urutan di Track B (Bagian 5).

### 3.1 Peta modul

| # | Modul | Fitur utama | Prioritas |
|---|---|---|---|
| M0 | Fondasi | Login, role, layout + sidebar, profil, master pengguna, master gedung + poligon, hari libur | Wajib, paling awal |
| M1 | Kamar & penghuni | Gedung → kamar → penghuni, kapasitas/occupancy, riwayat pindah kamar, musyrif per gedung | Wajib (dipakai rekap siswa) |
| **M2** | **Presensi** | **Detail di Bagian 4** | **Inti TA** |
| M3 | Perizinan | Ajukan izin keluar/pulang/sakit → disetujui/ditolak → keluar → kembali, deteksi terlambat kembali | Wajib (dipakai rekap: status izin) |
| M4 | Pelanggaran & pembinaan | Kategori pelanggaran + poin, catat pelanggaran, tindak lanjut pembinaan, akumulasi poin | Sedang |
| M5 | Kegiatan harian | Jadwal kegiatan asrama. **Kegiatan yang wajib hadir = sesi presensi siswa**, jadi tidak dibuat tabel ganda | Digabung ke M2 |
| M6 | Kunjungan orang tua | Jadwal kunjungan, check-in/check-out pengunjung | Sedang |
| M7 | Kesehatan | Keluhan, tindakan, status (observasi/rawat/rujuk/sembuh) | Sedang |
| M8 | Monitoring siswa | Profil 360°: kamar, kehadiran, izin, poin pelanggaran, kesehatan | Sedang (setelah M1–M7) |
| M9 | Pengumuman asrama | Pengumuman per gedung/kategori | Rendah |
| M10 | Laundry, barang pribadi | Ditandai *Missing* di analisis gap | Di luar scope TA |
| — | Dasbor | Ringkasan per peran: kehadiran hari ini, izin aktif, anomali minggu lalu | Setelah M2 |

### 3.2 Skema data non-presensi (ringkas)

| Tabel | Kolom penting |
|---|---|
| `users` (+ kolom tambahan) | Milik SiBoard: `role`, `kategori` (guru/karyawan/siswa/null). Cermin Master Data: `master_user_id`, `master_siswa_id`, `master_karyawan_id`, `username`, `nomor_induk` (NISN/NIP/NUPTK), `jenis_kelamin`, `no_hp`, `unit_kode`, `unit_nama`, `is_active` + `status_master`, `synced_at` |
| `gedung` | Cermin Master Data: `master_bangunan_id`, `kode`, `nama`, dan `poligon` bila `bangunan.area` di Master Data terisi (`area_dari_master = true`). Milik SiBoard: `jenis` (asrama/sekolah/masjid/kantor/lainnya), `peruntukan`, `is_active`, serta `poligon` selama area di Master Data kosong |
| `sinkronisasi_master` | Riwayat sinkronisasi: `status`, `sumber`, `pemicu`, `bagian`, `ringkasan` JSON, `pesan`, `mulai_at`, `selesai_at` |
| `kamar` | `gedung_id`, `nama`, `lantai`, `kapasitas` |
| `penghuni_kamar` | `kamar_id`, `user_id`, `no_kasur`, `tanggal_masuk`, `tanggal_keluar` (NULL = masih menghuni) |
| `musyrif_gedung` | `user_id`, `gedung_id`, `mulai`, `selesai` |
| `hari_libur` | `tanggal`, `keterangan`, `kategori` JSON (libur untuk siapa) |
| `izin` | `siswa_id`, `jenis` (keluar/pulang/sakit), `alasan`, `mulai`, `rencana_kembali`, `status` (diajukan/disetujui/ditolak/keluar/kembali), `diproses_oleh`, `kembali_at` |
| `kategori_pelanggaran` | `nama`, `tingkat` (ringan/sedang/berat), `poin` |
| `pelanggaran` | `siswa_id`, `kategori_pelanggaran_id`, `tanggal`, `deskripsi`, `poin`, `dicatat_oleh` |
| `pembinaan` | `pelanggaran_id`, `tindakan`, `status` (belum/proses/selesai), `ditangani_oleh` |
| `kunjungan` | `siswa_id`, `nama_pengunjung`, `hubungan`, `no_hp`, `jadwal`, `status`, `check_in_at`, `check_out_at` |
| `catatan_kesehatan` | `siswa_id`, `tanggal`, `keluhan`, `tindakan`, `status` |
| `pengumuman` | `judul`, `isi`, `target` JSON, `penulis_id`, `terbit_at` |

### 3.3 Navigasi (sidebar shadcn)

- **Presensi**: Presensi Saya · Riwayat Saya · Rekap Kehadiran · Sesi Presensi · Hari Libur
- **Deteksi Anomali**: Indikasi Fake GPS · Indikasi Titip Absen · Riwayat Batch · Model
- **Asrama**: Kamar & Penghuni · Izin · Pelanggaran · Kunjungan · Kesehatan · Monitoring Siswa · Pengumuman
- **Master**: Pengguna · Gedung & Area

---

## 4. Modul Presensi (detail)

### 4.1 Ruang lingkup

Sesuai Batasan Masalah: presensi **guru, karyawan, dan siswa asrama**, bukan presensi KBM.

> **Perubahan 26 November 2026:** presensi datang/pulang guru & karyawan dibangun sebagai **aplikasi terpisah**
> (Presensi Pegawai), bukan di SiBoard. SiBoard hanya menangani presensi siswa asrama. Rencana dan daftar perubahan
> SiBoard yang diperlukan ada di [../../PLAN-PRESENSI-PEGAWAI.md](../../PLAN-PRESENSI-PEGAWAI.md) (Bagian 8).
> **Sudah diterapkan 5 Desember 2026:** `KategoriPresensi` hanya `siswa`; sesi, hari libur, pantau, rekap, dan
> koreksi khusus siswa; pegawai tidak punya kategori presensi; sinkron pegawai hanya unit BOARDING. Contoh
> guru/karyawan yang masih tersisa di bagian lain dokumen ini adalah rancangan awal dan tidak berlaku lagi.

Tiga bagian besar:

1. **Presensi harian**: ambil GPS dari browser → validasi sesi & jam → geofencing poligon (ray casting) → simpan.
2. **Deteksi anomali mingguan**: isolation forest untuk indikasi fake GPS (FastAPI) + rule-based untuk
   indikasi titip absen (Laravel).
3. **Rekapitulasi**: rekap kehadiran, dasbor anomali (variansi mentah + log10 + skor), tinjauan manual
   yang sekaligus menjadi label *ground truth* untuk data riil.

### 4.2 Skema tabel presensi

**`sesi_presensi`**: jadwal yang wajib dihadiri

| Kolom | Tipe | Keterangan |
|---|---|---|
| `id` | bigint PK | |
| `nama` | varchar | "Masuk Kerja", "Subuh Berjamaah", "Apel Malam" |
| `kategori` | JSON | `["guru","karyawan"]` atau `["siswa"]` |
| `hari` | JSON | ISO-8601: `[1,2,3,4,5,6]` (1 = Senin … 7 = Minggu) |
| `jam_mulai`, `jam_selesai` | time | Jendela presensi. v1: tidak melewati tengah malam (`jam_selesai > jam_mulai`) |
| `batas_tepat_waktu` | time NULL | Lewat jam ini → `terlambat`. NULL → status `hadir` (mis. sesi pulang) |
| `peruntukan` | char(1) NULL | Khusus sesi siswa: `L` / `P` / NULL (semua), lihat 4.14 g |
| `is_active` | bool | |
| `keterangan` | text NULL | |

**`gedung_sesi_presensi`** (pivot): poligon gedung mana yang sah untuk sesi itu. PK (`sesi_presensi_id`, `gedung_id`).
FK gedung `restrict`: gedung yang masih menjadi lokasi sesi tidak bisa dihapus.

> **Sudah dibuat** (migrasi `2026_11_26_000001`, halaman **Presensi → Sesi Presensi** untuk admin & pengelola).
> Aturan yang dipakai:
>
> | Aturan | Isi |
> |---|---|
> | Jendela | Dibuka tepat `jam_mulai`, **ditutup tepat `jam_selesai`** (04.15–05.00 menerima 04.15:00 s.d. 04.59:59), jadi sesi bersambung 06.00–07.00 lalu 07.00–08.00 tidak bentrok |
> | Tepat waktu | Batas dibaca "sampai pukul": batas 04.30 → presensi s.d. 04.30:59 masih `tepat_waktu` |
> | Jam acuan | Jam **server** (`APP_TIMEZONE` Asia/Jakarta), bukan jam HP |
> | Bentrok | Dua sesi **aktif** ditolak bila kelompok peserta sama, ada hari yang sama, jam beririsan, dan peruntukan tidak saling meniadakan (putra vs putri boleh bersamaan). Sesi nonaktif tidak diperiksa |
> | Validasi | `jam_selesai > jam_mulai` (tidak melewati tengah malam), `jam_mulai ≤ batas < jam_selesai`, minimal 1 peserta, 1 hari, 1 lokasi; peruntukan hanya untuk sesi khusus siswa |
> | Siapa wajib | `JadwalSesi::untuk($user, $tanggal)`: akun aktif, kategori presensi termasuk peserta, hari berlaku; siswa juga harus menghuni kamar pada tanggal itu dan peruntukan cocok |

**`presensi`**: satu baris per kejadian presensi yang lolos validasi

| Kolom | Tipe | Keterangan |
|---|---|---|
| `id` | bigint PK | |
| `user_id` | FK users | |
| `sesi_presensi_id` | FK | |
| `gedung_id` | FK NULL | Poligon tempat titik terdeteksi |
| `tanggal` | date | Tanggal lokal (Asia/Jakarta) |
| `waktu` | datetime | **Waktu server** saat diterima (dasar status & window mingguan) |
| `waktu_perangkat` | datetime NULL | `GeolocationPosition.timestamp`, untuk diagnosis |
| `latitude`, `longitude` | **DOUBLE** | Disimpan mentah. Jangan `DECIMAL(10,7)`: pembulatan mengurangi variasi kecil yang justru jadi fitur |
| `akurasi` | double NULL | `coords.accuracy` dalam meter |
| `status` | varchar(20) | `tepat_waktu` / `terlambat` / `hadir` |
| `user_agent` | varchar(500) NULL | Audit. **IP tidak dipakai sebagai fitur** (Batasan e) |
| `created_at`, `updated_at` | timestamp | |

Index: UNIQUE (`user_id`, `sesi_presensi_id`, `tanggal`) mencegah presensi ganda dan double-tap, INDEX (`waktu`),
INDEX (`tanggal`, `sesi_presensi_id`).

Status `izin`, `sakit`, `alpa`, `libur` **tidak disimpan** di tabel ini. Status itu dihitung saat rekap
(4.5), supaya tabel `presensi` hanya berisi kejadian GPS nyata yang menjadi masukan model.

**`deteksi_anomali`**: satu baris per (pengguna, minggu)

| Kolom | Tipe | Keterangan |
|---|---|---|
| `user_id` | FK | |
| `minggu_mulai`, `minggu_selesai` | date | Senin, Minggu |
| `jumlah_presensi` | smallint | |
| `var_lat`, `var_lon` | double NULL | Variansi populasi (derajat²), **ditampilkan di dasbor** |
| `f_lat`, `f_lon` | double NULL | `log10(1e10 × var + ε)` |
| `skor` | double NULL | s(x, n) rentang 0..1 |
| `ambang` | double NULL | Ambang skor dari `contamination` terpilih |
| `label` | varchar(20) | `normal` / `anomali` / `data_kurang` |
| `model_versi` | varchar(50) | |
| `status_tinjauan` | varchar(20) | `belum` / `terkonfirmasi` / `bukan_anomali` |
| `catatan_tinjauan`, `ditinjau_oleh`, `ditinjau_at` | | Label *ground truth* data riil |
| `sampel_acak` | bool | Baris berlabel normal yang diambil acak untuk ikut ditinjau (lihat Risiko R5) |

UNIQUE (`user_id`, `minggu_mulai`) supaya batch aman diulang (upsert). INDEX (`minggu_mulai`, `label`).

**`indikasi_titip_absen`**: satu baris per pasangan presensi yang memenuhi aturan

`presensi_a_id`, `presensi_b_id`, `user_a_id`, `user_b_id` (selalu `user_a_id < user_b_id`), `sesi_presensi_id`,
`tanggal`, `minggu_mulai`, `jarak_meter`, `selisih_detik`, kolom tinjauan (sama seperti di atas).
UNIQUE (`presensi_a_id`, `presensi_b_id`).

**`riwayat_deteksi`**: log tiap batch

`minggu_mulai`, `jenis` (`isolation_forest` / `titip_absen`), `status` (`sukses` / `gagal`),
`jumlah_diproses`, `jumlah_anomali`, `model_versi`, `durasi_ms`, `pesan`.

Format `gedung.poligon`: array `[[lat, lng], [lat, lng], …]` (urutan Leaflet), minimal 3 titik, tanpa titik
penutup. Tulis formatnya di satu tempat (komentar migrasi + type TS) agar tidak tertukar dengan GeoJSON `[lng, lat]`.
Tidak memakai tipe spasial MySQL (`ST_Contains`) karena proposal meminta ray casting diimplementasikan di backend Laravel.

### 4.3 Alur presensi harian

**Halaman `/presensi` (pengguna)**

> Khusus siswa asrama (status izin/sakit/alpa, kasus khusus, pantau & koreksi musyrif): lihat **4.14**.

1. Controller mengirim props: sesi milik kategori pengguna yang berlaku hari ini (status: belum dibuka / dibuka /
   sudah presensi / ditutup), poligon gedung yang sah per sesi, jam server, dan flag hari libur.
2. Pengguna menekan **Presensi** pada kartu sesi yang sedang dibuka.
3. Browser mengambil posisi:

   ```ts
   navigator.geolocation.getCurrentPosition(onSukses, onGagal, {
     enableHighAccuracy: true,
     timeout: 20_000,
     maximumAge: 0, // WAJIB 0: posisi cache = koordinat identik antarhari = variansi palsu 0 (false positive fake GPS)
   });
   ```

4. Peta Leaflet menampilkan titik, lingkaran akurasi, dan poligon. `lib/geo.ts` memberi tanda "di dalam/luar
   area" sebelum dikirim. **Ini hanya untuk tampilan; keputusan tetap di server.**
5. Kirim `router.post('/presensi', { sesi_presensi_id, latitude, longitude, akurasi, waktu_perangkat })`.
6. Server memvalidasi (urutan di bawah), menyimpan, lalu redirect dengan flash → toast sonner.

**Urutan validasi di `PresensiService::catat()` (server)**

| # | Cek | Gagal → pesan | Skenario |
|---|---|---|---|
| 1 | Form request: lat ∈ [-90, 90], lng ∈ [-180, 180], akurasi ≥ 0 | 422 per field | |
| 2 | Sesi aktif dan `kategori` pengguna ada di `sesi.kategori` | "Sesi ini bukan untuk kategori Anda." | |
| 3 | Hari ini termasuk `sesi.hari` dan bukan hari libur | "Tidak ada sesi {nama} hari ini." | |
| 4 | Jam **server** di antara `jam_mulai`–`jam_selesai` | "Presensi {nama} hanya dibuka pukul 04.15–05.00." | P03 |
| 5 | Belum presensi sesi ini hari ini | "Anda sudah presensi {nama} hari ini." | |
| 6 | (Opsional) `akurasi ≤ PRESENSI_AKURASI_MAKS_METER` | "Akurasi GPS ±{n} m terlalu rendah. Pindah ke area terbuka lalu coba lagi." | |
| 7 | Titik di dalam salah satu poligon gedung sesi (ray casting) | "Anda berada di luar area presensi." | P02 |
| 8 | Simpan: `status` = `tepat_waktu` bila `waktu ≤ batas_tepat_waktu`, selain itu `terlambat` (`hadir` bila batas NULL) | — | P01, P05 |

Cek 5 dibantu UNIQUE index: tangkap `UniqueConstraintViolationException` lalu kembalikan pesan yang sama
(menangani dua request bersamaan). Route diberi `throttle:10,1`.

**Error di sisi browser (P04)**

| `GeolocationPositionError` | Pesan |
|---|---|
| `PERMISSION_DENIED` | "Izinkan akses lokasi untuk situs ini di pengaturan browser, lalu muat ulang halaman." + panduan singkat Chrome Android |
| `POSITION_UNAVAILABLE` | "Lokasi tidak tersedia. Aktifkan GPS/Lokasi di HP." |
| `TIMEOUT` | "GPS terlalu lama merespons. Coba di area terbuka." + tombol coba lagi |
| `window.isSecureContext === false` | "Presensi harus dibuka lewat https://" |

**Catatan HTTPS**: browser HP hanya memberi lokasi di `https://` (atau `localhost`). Untuk uji di HP pakai
vhost SSL Laragon atau tunnel (`cloudflared tunnel --url http://localhost:8000`).

### 4.4 Geofencing: ray casting & editor poligon

`app/Services/Presensi/Geo.php`:

```php
/** @param array<int, array{0: float, 1: float}> $poligon  [[lat, lng], ...] */
public static function titikDalamPoligon(float $lat, float $lng, array $poligon): bool
{
    $dalam = false;
    $n = count($poligon);
    for ($i = 0, $j = $n - 1; $i < $n; $j = $i++) {
        [$yi, $xi] = $poligon[$i];          // y = latitude, x = longitude
        [$yj, $xj] = $poligon[$j];
        $memotong = (($yi > $lat) !== ($yj > $lat))
            && ($lng < ($xj - $xi) * ($lat - $yi) / ($yj - $yi) + $xi);
        if ($memotong) {
            $dalam = ! $dalam;               // ganjil = di dalam (even-odd rule)
        }
    }
    return $dalam;
}

public static function jarakMeter(float $lat1, float $lng1, float $lat2, float $lng2): float
{
    $dLat = deg2rad($lat2 - $lat1);
    $dLng = deg2rad($lng2 - $lng1);
    $h = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;
    return 2 * 6_371_000 * asin(min(1.0, sqrt($h)));   // haversine, sama dengan rumus Sub-bab 2.2.2
}
```

- Pembagian aman: bagian kedua kondisi hanya dievaluasi bila `yi ≠ yj`.
- Bidang datar lat/lng cukup untuk lahan berukuran ratusan meter dan tidak melintasi garis 180°.
- Unit test minimal: titik di dalam, di luar, poligon cekung (bentuk L), titik dekat sudut, dan meniru uji
  20 titik pada penelitian Hakim dkk. (Sub-bab 2.2.4).

**Editor area (`/master/gedung/{gedung}/area`)**

- Klik peta untuk menambah titik, seret untuk menggeser, hapus titik, urungkan.
- Tombol **"Tambah titik dari GPS"**: petugas berjalan ke tiap sudut lahan lalu menekan tombol (menampilkan akurasi).
- Validasi server: ≥ 3 titik, koordinat valid, tidak ada sisi yang saling memotong (cek sederhana O(n²) cukup).
- Satu poligon per gedung (sesuai Sub-bab 3.4.4). Data demo memakai poligon contoh; poligon riil Yayasan Putra
  Harapan digambar di lokasi.

### 4.5 Rekap kehadiran

`RekapKehadiran` menghitung status untuk rentang tanggal (maks. 31 hari per permintaan):

```
untuk setiap tanggal d, setiap sesi s yang aktif & berlaku di hari d,
setiap pengguna u dengan kategori ∈ s.kategori:
    status = StatusKehadiran::untuk(u, s, d)       → urutan lengkap di 4.14 b:
             tidak_wajib → koreksi petugas → presensi GPS → izin/sakit → belum → alpa
```

Status tidak disimpan, jadi izin susulan atau koreksi petugas langsung tercermin di rekap. Untuk siswa,
"wajib" berarti menghuni kamar pada tanggal d dan peruntukan sesi cocok (4.14 b).

Halaman `/presensi/rekap`: filter periode, kategori, gedung/kamar, nama. Tabel per pengguna (jumlah tiap status,
persentase hadir) dan tampilan matriks harian. Ekspor CSV (`StreamedResponse`). Musyrif dibatasi ke siswa
di gedung binaannya lewat Policy.

### 4.6 Batch deteksi mingguan (sisi Laravel)

`routes/console.php`:

```php
Schedule::command('presensi:deteksi-mingguan')
    ->weeklyOn(1, '00:01')
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping();
```

Dev: `php artisan schedule:work`. Server Windows: Task Scheduler menjalankan `php artisan schedule:run` tiap menit.

`DeteksiAnomaliMingguan` (opsi `--minggu=YYYY-MM-DD` hanya untuk pengembangan) → `DeteksiMingguan::jalankan($senin)`:

1. Tentukan minggu lalu Senin 00.00 – Minggu 23.59.59 waktu lokal.
2. Ambil `presensi` (user_id, waktu, latitude, longitude, gedung_id) pada rentang itu.
3. `AnomaliClient::deteksi()`: `Http::withToken(config('presensi.ml.token'))->timeout(60)->retry(3, 2000)->post('/v1/deteksi', …)`.
4. Upsert `deteksi_anomali` per (user_id, minggu_mulai), lalu tandai sampel acak baris `normal` untuk ditinjau (R5).
5. Jalankan `TitipAbsenDetector` untuk minggu yang sama (4.9).
6. Tulis `riwayat_deteksi` (sukses/gagal, jumlah, durasi, versi model, pesan error).
7. Bila FastAPI mati: status `gagal`, presensi tetap normal, command bisa diulang tanpa duplikasi.

**Laravel yang menentukan minggu**, lalu mengirim `minggu_mulai` bersama data. FastAPI tidak menghitung ulang
batas minggu dari timestamp, jadi tidak ada selisih zona waktu antara PHP dan Python.

D04 terpenuhi karena batch hanya membaca dan berjalan di proses terpisah dari request presensi.

### 4.7 Layanan ML (FastAPI)

Struktur:

```
ml-service/
  app/
    main.py          # GET /health, POST /v1/deteksi
    features.py      # feature engineering: DIPAKAI train.py & main.py
    schemas.py       # pydantic: PresensiIn, DeteksiRequest, HasilPengguna, DeteksiResponse
    model_store.py   # muat model/isolation_forest.joblib + model/metadata.json sekali saat startup
  generate_synthetic.py
  train.py           # pelatihan + eksperimen + laporan
  notebooks/         # eksplorasi untuk Bab IV (Colab/Jupyter)
  model/             # isolation_forest.joblib, metadata.json, laporan.json
  tests/             # pytest
  requirements.txt   # versi scikit-learn DIKUNCI (joblib harus dimuat dengan versi yang sama saat training)
  Dockerfile
```

**Kontrak API** (auth: header `Authorization: Bearer <ML_SERVICE_TOKEN>`)

```jsonc
// POST /v1/deteksi
{
  "minggu_mulai": "2026-11-16",
  "min_presensi": 3,
  "presensi": [
    { "user_id": 12, "waktu": "2026-11-16T04:21:07", "latitude": -7.40123456789, "longitude": 109.23456789012, "gedung_id": 3 }
  ]
}
// 200
{
  "model_versi": "if-sintetis-2026.12.01",
  "eps": 0.001,
  "ambang": 0.61,
  "hasil": [
    { "user_id": 12, "jumlah_presensi": 14, "var_lat": 2.0e-9, "var_lon": 1.7e-9,
      "f_lat": 1.30, "f_lon": 1.23, "skor": 0.42, "label": "normal" }
  ]
}
```

**Feature engineering (`features.py`)**, satu fungsi untuk training & inferensi:

1. Bersihkan: buang nilai kosong, duplikat, koordinat di luar rentang.
2. Kelompokkan per (user_id, minggu_mulai).
3. Variansi **populasi**: `var(ddof=0)`. Default pandas `.var()` memakai n−1, jadi `ddof=0` wajib ditulis.
4. `f = log10(1e10 * var + eps)` dengan `eps = 0.001` (variansi nol → −3).
5. `jumlah_presensi < min_presensi` → `label = "data_kurang"`, tidak dinilai model. Dengan 1 titik variansinya
   selalu 0 dan pasti terbaca seperti fake GPS.

**Skor & label sesuai rumus Bab II**: scikit-learn mengembalikan *negatif* skor paper, jadi dibalik:

```python
skor = -model.score_samples(X)     # = s(x, n) pada Sub-bab 2.5.2, rentang 0..1, makin besar makin anomali
ambang = -model.offset_            # ditentukan oleh contamination saat fit
label = np.where(skor > ambang, "anomali", "normal")
```

`metadata.json` menyimpan: versi model, `eps`, `contamination`, `ambang`, `n_estimators`, `max_samples`,
`random_state`, versi scikit-learn, tanggal latih, sumber data (sintetis/riil).

### 4.8 Data sintetis & pelatihan

**`generate_synthetic.py`** (NumPy + pandas):

- Pengguna guru, karyawan, siswa. Tiap pengguna punya titik dasar di dalam poligon gedung sesuai kategorinya.
- Jadwal: guru/karyawan 2 sesi/hari × 6 hari, siswa 2–3 sesi/hari × 7 hari, ditambah ketidakhadiran acak.
- Normal: titik dasar + noise Gaussian σ ~ U(3, 15) m. Konversi meter → derajat:
  `dlat = m / 111_320`, `dlng = m / (111_320 × cos(lat))`. Titik di luar poligon dibuang (Sub-bab 3.4.4).
- Fake GPS: koordinat konstan (σ = 0) atau σ sangat kecil (≤ 0,1 m) selama satu minggu, ditambah kasus "sebagian
  minggu" sebagai kasus sulit.
- Titip absen: pasangan pengguna, sesi sama, jarak 0–2 m, selisih ≤ 60 detik.
- **Dua label terpisah**: `label_fake_gps` per (pengguna, minggu) untuk evaluasi isolation forest, dan
  `label_titip_absen` per pasangan presensi untuk skenario D03. Isolation forest tidak dievaluasi dengan label titip absen.
- Ukuran: lihat Risiko R4 (target ≥ 1.500 baris fitur dan ≥ 40 baris anomali).
- Simpan `seed` supaya data bisa dibangkitkan ulang persis sama.

**`train.py`** (Sub-bab 3.4.6):

1. Bangun tabel fitur dengan `features.hitung_fitur()`.
2. Split berstrata 70:10:20 (`random_state=42`).
3. `IsolationForest(n_estimators=100, max_samples=256, random_state=42)`.
4. Pilih `contamination` dari kandidat di sekitar proporsi anomali (mis. 0,01; 0,02; 0,03; 0,05; 0,08) berdasarkan
   F1 di data validasi. Data uji tidak disentuh.
5. Eksperimen pembanding: fitur mentah (`var_lat`, `var_lon`) vs log10 (`f_lat`, `f_lon`) dengan split, parameter,
   dan seed sama. Tiap skenario memilih contamination sendiri.
6. Sensitivitas ε ∈ {1; 0,1; 0,01; 0,001} di data validasi.
7. Laporan di data uji: confusion matrix, accuracy, precision, recall, F1. Histogram fitur normal vs anomali
   (mentah & log10), scatter f_lat × f_lon. Simpan ke `model/laporan.json` + gambar PNG untuk Bab IV.
8. Simpan model final + `metadata.json`.

**Retraining data riil (bulan ke-2)**: `php artisan presensi:ekspor-dataset --dari= --sampai=` menghasilkan CSV
presensi mentah + label tinjauan, lalu `train.py --data <csv> --sumber riil` dan versi model baru.
Ganti file model, restart FastAPI. Laravel tidak berubah.

### 4.9 Titip absen (rule-based, di Laravel)

`TitipAbsenDetector::jalankan($senin)`:

```
untuk setiap (tanggal, sesi) di minggu itu:
    urutkan presensi berdasarkan waktu
    jendela geser: bandingkan tiap presensi dengan presensi berikutnya selama selisih ≤ T detik
        bila user berbeda dan Geo::jarakMeter(a, b) ≤ D meter → simpan pasangan (user_a_id < user_b_id)
```

- Kompleksitas O(n·k), bukan O(n²), karena jendela waktu kecil.
- `D` dan `T` di `config/presensi.php` (`TITIP_ABSEN_JARAK_METER`, `TITIP_ABSEN_SELISIH_DETIK`). Mulai dari 2 m dan
  60 detik, **lalu kalibrasi dengan data riil** (lihat Risiko R7).
- Dasbor menampilkan juga **frekuensi pasangan** dalam seminggu: pasangan yang sama tertangkap berkali-kali jauh
  lebih kuat indikasinya daripada kejadian tunggal.

### 4.10 Dasbor rekap anomali & tinjauan

| Halaman | Isi | Skenario |
|---|---|---|
| `/presensi/anomali` | Pilih minggu. Kartu ringkas (diproses, anomali, data kurang, sudah ditinjau). Tabel: nama, kategori, jumlah presensi, var_lat, var_lon, f_lat, f_lon, skor, ambang, label, status tinjauan. Filter kategori/label/status tinjauan. Scatter f_lon × f_lat berwarna per label | R01, R02 |
| `/presensi/anomali/{deteksi}` | Detail pengguna-minggu: angka variansi mentah & log10, skor vs ambang, peta semua titik presensi minggu itu + poligon, tabel presensi harian (waktu, akurasi, gedung, status). Form tinjauan: *Terkonfirmasi* / *Bukan anomali* + catatan | R03 |
| `/presensi/titip-absen` | Daftar pasangan: dua nama, sesi, tanggal, jarak (m), selisih (detik), frekuensi pasangan minggu itu, status tinjauan | R03 (rule-based) |
| `/presensi/titip-absen/{indikasi}` | Dua titik di peta, rincian kedua presensi, form tinjauan | |
| `/presensi/deteksi/riwayat` | Log batch: minggu, jenis, status, jumlah, durasi, versi model, pesan error | D01 |
| `/presensi/model` | Isi `metadata.json` + `laporan.json`: parameter, contamination terpilih, metrik uji, tabel sensitivitas ε, mentah vs log10 | Bab IV |

Untuk daftar yang berat, data dipaginasi dan ringkasan dikirim sebagai props `Inertia::defer()`, sehingga halaman tampil dulu dan angka ringkasan menyusul.

### 4.11 Route presensi

Halaman web memakai `routes/web.php` (Inertia, sesi) dengan path yang sama tanpa prefix `/api/v1`; daftar
route web untuk presensi siswa ada di 4.14 h. Keduanya memanggil Service yang sama (`app/Services/Presensi`).

Endpoint REST API untuk aplikasi mobile & sistem lain (`boarding/routes/api.php`, grup `prefix('v1')`):

```php
Route::middleware(['auth:sanctum', 'aktif'])->group(function () {
    Route::get('presensi/hari-ini', [PresensiController::class, 'hariIni']);   // sesi aktif + status saya
    Route::post('presensi', [PresensiController::class, 'store'])->middleware('throttle:10,1');
    Route::get('presensi/riwayat', RiwayatController::class);

    Route::middleware('role:admin,pengelola,musyrif')->group(function () {
        Route::get('presensi/rekap', [RekapController::class, 'index']);
        Route::get('presensi/rekap/ekspor', [RekapController::class, 'ekspor']);       // CSV
    });

    Route::middleware('role:admin,pengelola')->group(function () {
        Route::apiResource('presensi/sesi', SesiController::class)->except('show');
        Route::apiResource('presensi/hari-libur', HariLiburController::class)->except('show');
        Route::get('presensi/anomali', [AnomaliController::class, 'index']);
        Route::get('presensi/anomali/{deteksi}', [AnomaliController::class, 'show']);
        Route::get('presensi/titip-absen', [TitipAbsenController::class, 'index']);
        Route::get('presensi/titip-absen/{indikasi}', [TitipAbsenController::class, 'show']);
        Route::put('presensi/tinjauan/{jenis}/{id}', TinjauanController::class);
    });

    Route::middleware('role:admin')->group(function () {
        Route::get('presensi/deteksi/riwayat', RiwayatDeteksiController::class);
        Route::get('presensi/model', ModelController::class);
    });
});
```

Editor poligon gedung sudah ada (`/master/gedung/{gedung}/area`). Halaman di tabel 4.10 adalah halaman Inertia
di `resources/js/Pages/Presensi`. Karena `navigator.geolocation` hanya jalan di *secure context*, aplikasi
produksi wajib HTTPS (localhost dikecualikan saat pengembangan).

### 4.12 Pengujian

| Skenario proposal | Jenis | Lokasi test |
|---|---|---|
| P01 di dalam poligon → diterima | Feature | `tests/Feature/Presensi/PresensiTest.php` |
| P02 di luar poligon → ditolak + pesan | Feature | idem |
| P03 di luar jam → ditolak | Feature (waktu dibekukan dengan `$this->travelTo()`) | idem |
| P04 izin lokasi ditolak | Uji manual black box di HP (logika browser) | Lembar uji Bab IV |
| P05 semua atribut tersimpan | Feature | idem |
| D01 batch jalan, FastAPI dipanggil | Feature (`Http::fake()`) + uji end-to-end dengan FastAPI hidup | `DeteksiMingguanTest.php` |
| D02 skor & label tersimpan per pengguna-minggu | Feature | idem |
| D03 pasangan berdekatan tercatat | Feature | `TitipAbsenTest.php` |
| D04 presensi saat batch berjalan | Desain (proses terpisah) + uji manual | Bab IV |
| D05 variansi nol → f = −3, label anomali, tanpa error | pytest + Feature | `ml-service/tests`, `DeteksiMingguanTest.php` |
| R01–R03 dasbor tampil, filter, detail | Feature (assert JSON endpoint) + hak akses per role | `AnomaliApiTest.php` |
| Ray casting & haversine | Unit | `tests/Unit/GeoTest.php` |
| Fitur & skor | pytest: ddof=0, eps, data_kurang, skor = −score_samples | `ml-service/tests/test_features.py` |

Black box testing (Sub-bab 3.7) tetap dilakukan manual di HP Redmi Note 13 Pro 5G, dengan hasil dicatat di tabel P/D/R.

### 4.13 Konfigurasi `.env`

```
APP_TIMEZONE=Asia/Jakarta
DB_CONNECTION=mysql
DB_DATABASE=siboard

ML_SERVICE_URL=http://127.0.0.1:8001
ML_SERVICE_TOKEN=<acak-panjang>
ML_SERVICE_TIMEOUT=60

PRESENSI_AKURASI_MAKS_METER=        # kosong = tidak dibatasi (akurasi hanya disimpan)
PRESENSI_MIN_PER_MINGGU=3
PRESENSI_BATAS_KOREKSI_HARI=2       # koreksi manual & izin susulan maks. H+2 (lihat 4.14)
TITIP_ABSEN_JARAK_METER=2
TITIP_ABSEN_SELISIH_DETIK=60
```

### 4.14 Presensi mandiri siswa asrama: status, alur, dan rencana implementasi

Bagian ini merinci presensi **oleh siswa sendiri dari HP-nya**, dan bagaimana presensi itu bertemu modul yang
sudah ada di SiBoard (izin, kesehatan, kamar, pelanggaran). Alur GPS-nya sama dengan 4.3; yang ditambahkan di
sini adalah status, kasus khusus, koreksi petugas, dan pemantauan langsung oleh musyrif.

#### a. Prinsip: siswa hanya menekan "Hadir"; izin & sakit lewat modul Izin

Di layar presensi siswa **tidak ada pilihan "Izin" atau "Sakit"**. Tombolnya hanya satu: **Presensi** (dengan GPS).
Siswa yang tidak bisa hadir mengajukan izin (keluar/pulang/sakit) lewat modul Izin, dan musyrif menyetujuinya.

| Alasan | Penjelasan |
|---|---|
| Bisa diverifikasi | Kalau siswa bisa memilih "sakit" sendiri, siapa pun bisa tidak ikut subuh dengan satu klik. Lewat Izin, ada musyrif yang menyetujui. |
| Data model tetap bersih | Tabel `presensi` hanya berisi kejadian GPS nyata (4.2). Itu masukan Isolation Forest; status tanpa koordinat akan merusak variansi. |
| Satu sumber data | Alur izin (`diajukan → disetujui → keluar → kembali`) sudah ada dan dipakai juga oleh dasbor & Parent App. Tidak ada "izin versi presensi" yang bisa berbeda. |
| Tetap praktis | Di kartu sesi ada tombol **"Tidak bisa hadir?"** yang membuka form izin dengan waktu sesi sudah terisi. |

Status akhir **dihitung** saat ditampilkan (halaman hari ini, pantau, rekap), bukan disimpan. Satu-satunya status
yang disimpan selain presensi GPS adalah **koreksi manual petugas** (lihat d).

#### b. Status kehadiran per siswa per sesi

| Status | Arti | Sumber | Masuk hitungan |
|---|---|---|---|
| `tepat_waktu` | Presensi GPS sebelum/tepat `batas_tepat_waktu` | `presensi` | hadir |
| `terlambat` | Presensi GPS setelah batas, masih di dalam jendela sesi | `presensi` | hadir (ditandai terlambat) |
| `izin` | Sedang di luar asrama dengan izin keluar/pulang yang menutupi jendela sesi | `izin` | berhalangan |
| `sakit` | Izin sakit disetujui yang menutupi jendela sesi | `izin` (jenis sakit) | berhalangan |
| `alpa` | Jendela sesi sudah tutup, tidak ada presensi, izin, atau koreksi | dihitung | tidak hadir |
| `belum` | Jendela sesi belum tutup dan belum presensi | dihitung | sementara, belum dihitung |
| `tidak_wajib` | Hari libur, sesi tidak berlaku hari itu, peruntukan sesi beda (putra/putri), belum/tidak menghuni kamar, akun nonaktif | dihitung | tidak dihitung sama sekali |
| *(penanda)* `manual` | Status berasal dari koreksi petugas, bukan GPS | `koreksi_kehadiran` | sesuai status koreksinya |

Usulan rumus (perlu disepakati, lihat i):
**persentase kehadiran = (tepat_waktu + terlambat) ÷ (wajib − izin − sakit) × 100%**. Izin & sakit tidak
menurunkan persentase; alpa menurunkan.

**Urutan penentuan status** (satu fungsi `StatusKehadiran::untuk($siswa, $sesi, $tanggal)`, dipakai semua halaman):

```
1. tidak wajib?              → tidak_wajib   (libur / hari sesi / peruntukan / tidak menghuni kamar pada tanggal itu / nonaktif)
2. ada koreksi petugas?      → status koreksi (+ penanda manual)
3. ada presensi GPS?         → tepat_waktu / terlambat
4. ada izin yang menutupi?   → sakit (jenis sakit) / izin (keluar, pulang)
5. jendela belum tutup?      → belum          (bila ada izin "diajukan" → tampil "menunggu persetujuan izin")
6. selain itu                → alpa
```

"Izin menutupi jendela sesi" berarti rentang izin **beririsan** dengan `[tanggal + jam_mulai, tanggal + jam_selesai]`:

| Jenis izin | Rentang yang dianggap berhalangan | Alasan |
|---|---|---|
| keluar / pulang | `keluar_at` s.d. **lebih awal** antara `kembali_at` dan `rencana_kembali` | Izin baru berlaku saat benar-benar keluar. Izin disetujui tapi belum berangkat → tetap wajib presensi. Melewati rencana kembali **tidak** dimaafkan (sudah ada pelanggaran "Terlambat kembali dari izin"). |
| sakit | `mulai` s.d. `kembali_at` (bila sudah sembuh) atau `rencana_kembali` | Izin sakit tidak punya tahap "keluar" (lihat `AlurIzin`). |

Hanya izin berstatus `disetujui`, `keluar`, atau `kembali` yang dihitung. Izin `diajukan`, `ditolak`, atau
`dibatalkan` tidak memaafkan.

#### c. Apa yang bisa dan tidak bisa dilakukan siswa

| Bisa | Tidak bisa |
|---|---|
| Presensi GPS pada sesi yang sedang dibuka | Memilih "hadir" tanpa GPS |
| Melihat peta: posisinya, lingkaran akurasi, dan area sah | Presensi di luar jendela waktu (jam **server**) |
| "Tidak bisa hadir?" → ajukan izin sakit/keluar dari kartu sesi | Presensi dua kali untuk sesi yang sama |
| Melihat riwayat & ringkasan bulan ini (kalender + persentase) | Mengubah atau menghapus presensi yang sudah tercatat |
| Melihat status izin yang diajukan (menunggu / disetujui) | Presensi untuk orang lain (dideteksi sebagai indikasi titip absen, 4.9) |

#### d. Yang dilakukan musyrif & pengelola

1. **Pantau sesi berjalan** (`/presensi/pantau`): untuk tiap sesi yang sedang/baru dibuka, ringkasan
   *hadir · terlambat · izin · sakit · belum* dan daftar siswa binaan (musyrif: hanya gedung binaannya, seperti
   modul lain). Diperbarui berkala (`usePoll` Inertia, mis. tiap 30 detik) selama jendela sesi terbuka.
2. **Koreksi manual** dari daftar pantau atau rekap. Dipakai untuk siswa yang HP-nya rusak, disita, atau
   baterainya habis, atau yang GPS-nya gagal padahal hadir.
   - Status koreksi: `hadir`, `izin`, `sakit`, `alpa`. Alasan wajib diisi, nama petugas dicatat.
   - Batas: maksimal `PRESENSI_BATAS_KOREKSI_HARI` (H+2) setelah tanggal sesi. Lewat batas hanya pengelola/admin.
   - Koreksi **tidak** masuk tabel `presensi`, jadi **tidak ikut** deteksi anomali.
3. **Beri izin sakit dari catatan kesehatan**: saat mencatat kesehatan berstatus `istirahat`/`dirujuk`, ada
   pilihan "Beri izin sakit sampai …". Ini membuat izin jenis sakit yang langsung `disetujui`, sehingga semua sesi
   di rentang itu otomatis `sakit`. Saat catatan diubah ke `sembuh`, izin sakitnya ditandai `kembali`.
4. **Izin susulan**: izin sakit boleh disetujui setelah sesi lewat (sakit malam hari, baru disetujui pagi).
   Karena status dihitung, `alpa` otomatis berubah menjadi `sakit`. Batasnya sama, H+2.
5. **Tindak lanjut alpa**: dari rekap ada tombol **"Catat pelanggaran"** (kategori mis. "Tidak mengikuti sholat
   berjamaah") yang membuka form pelanggaran. **Tidak otomatis**, supaya musyrif sempat mengecek dulu.

#### e. Alur waktu satu sesi (contoh: Subuh berjamaah 04.15–05.00, tepat waktu ≤ 04.30)

```
 sebelum 04.15         04.15 sesi dibuka              04.30 batas tepat waktu   05.00 sesi ditutup         setelahnya (s.d. H+2)
 ───────────────       ─────────────────────────────  ───────────────────────   ────────────────────────   ─────────────────────────
 Siswa: kartu          Siswa: tekan Presensi → GPS    presensi setelah ini      siswa tanpa presensi &     izin sakit yang disetujui
 "dibuka 04.15"        → peta → kirim                 tercatat "terlambat"      tanpa izin → "alpa"        susulan mengubah alpa → sakit;
 + tombol "Tidak       Server: validasi 4.3 (jam,                               Pantau berhenti polling    koreksi manual petugas
 bisa hadir?"          area, ganda) → simpan                                    Dasbor: "N alpa subuh"     (HP rusak, GPS gagal, dst.)
                       Musyrif: layar pantau terisi
                       langsung (hadir / belum)
```

Di sisi siswa (halaman `/presensi`):

1. Halaman memuat **kartu per sesi hari ini** dengan status masing-masing (`belum dibuka` / `dibuka` /
   `sudah presensi 04.22 · tepat waktu` / `izin sakit disetujui` / `ditutup · alpa`).
2. Pada sesi yang dibuka, siswa menekan **Presensi**. Browser mengambil GPS (`maximumAge: 0`, 4.3).
3. Peta menampilkan titik + lingkaran akurasi + poligon sah. Bila di luar area, tombol kirim tetap bisa ditekan,
   tapi ada peringatan; keputusan tetap di server.
4. Server menjalankan validasi 4.3 lalu **langsung mengembalikan status** (`tepat_waktu`/`terlambat`) lewat toast.
   Kartu berubah menjadi "Sudah presensi".
5. Bila GPS gagal: pesan sesuai jenis galat (4.3), tombol coba lagi, dan saran "Bila tetap gagal, lapor ke musyrif
   sebelum 05.00" (musyrif memakai koreksi manual).

#### f. Kasus khusus

| Kasus | Yang terjadi |
|---|---|
| Sakit di kamar sebelum subuh | Siswa: "Tidak bisa hadir?" → izin sakit (`diajukan`) → kartu "menunggu persetujuan". Musyrif setuju (sebelum atau sesudah sesi) → `sakit`. |
| Musyrif menemukan siswa sakit | Catat kesehatan `istirahat` + "beri izin sakit sampai …" → semua sesi di rentang itu `sakit`. |
| HP rusak / disita / baterai habis, siswa hadir | Musyrif: koreksi manual `hadir` + alasan. Tidak masuk deteksi anomali. |
| Siswa memang tidak boleh/punya HP | Lihat i.1. Untuk siswa tertentu, musyrif bisa mencatat kehadiran lewat koreksi (pantau = absen manual). |
| Izin keluar disetujui tapi belum berangkat | Tetap wajib presensi; izin baru berlaku sejak dicatat **keluar**. |
| Terlambat kembali dari izin keluar | Sesi setelah `rencana_kembali` → `alpa` (plus pelanggaran "Terlambat kembali dari izin" bila dicatat). |
| Izin pulang beberapa hari | Semua sesi dari `keluar_at` sampai kembali → `izin`. |
| Siswa baru ditempatkan di kamar hari ini | Wajib mulai `tanggal_masuk` penempatan; sebelumnya `tidak_wajib`. |
| Pindah kamar/gedung | Peruntukan & gedung baru berlaku sejak tanggal pindah. |
| Siswa lulus/mutasi (sinkronisasi Master Data) | Penempatan ditutup, akun nonaktif → `tidak_wajib` sejak tanggal keluar; riwayat tetap. |
| Hari libur / sesi dibatalkan | `hari_libur` untuk kategori siswa → semua sesi hari itu `tidak_wajib`. |
| Kegiatan resmi (lomba, study tour) | Opsional: jenis izin `dispensasi` yang bisa dibuat massal oleh petugas (i.4). Sementara itu pakai izin keluar per siswa. |
| GPS dalam ruangan meleset | Poligon masjid/asrama sebaiknya mencakup halaman; pesan menyarankan pindah ke area terbuka; akurasi tersimpan. |
| Presensi dua kali / double-tap | Ditolak (UNIQUE `user_id, sesi_presensi_id, tanggal`). |
| Teman login dengan NISN orang lain di HP-nya | Dua akun, titik sama, selisih detik → **indikasi titip absen** (4.9). Catatan: sandi awal akun siswa di Master Data adalah tanggal lahir, jadi siswa perlu diminta menggantinya (permintaan API ganti sandi ke tim Master Data). |

#### g. Perubahan data

Tabel `presensi` (4.2) **tidak berubah**. Tambahan:

| Tabel / kolom | Isi |
|---|---|
| `sesi_presensi.peruntukan` | `char(1)` NULL: `L` / `P` / NULL (semua). Mis. "Apel malam putri" hanya untuk siswi. |
| `gedung_sesi_presensi` | (sudah di 4.2) poligon sah per sesi: masjid untuk sholat, asrama untuk apel. |
| `hari_libur` | (sudah di 4.2) `tanggal`, `keterangan`, `kategori` JSON. |
| **`koreksi_kehadiran`** (baru) | `user_id`, `sesi_presensi_id`, `tanggal`, `status` (`hadir`/`izin`/`sakit`/`alpa`), `alasan`, `dicatat_oleh`, timestamps. UNIQUE (`user_id`, `sesi_presensi_id`, `tanggal`). FK restrict ke `users` (masuk `User::punyaRiwayat()`). |
| `JenisIzin::Dispensasi` | **Dibuat.** Kegiatan resmi; dibuat massal petugas (`POST /asrama/izin/dispensasi`, satu surat tugas, kolom `izin.kelompok`), langsung disetujui, dihitung `izin`. |
| `config/presensi.php` | `akurasi_maks_meter`, `min_per_minggu`, `batas_koreksi_hari`, `titip_absen.*`, `poll_pantau_detik`. |

#### h. Rencana kode (pola sama dengan modul lain: Service + FormRequest + controller Web & API)

| Lapisan | Isi |
|---|---|
| `app/Services/Presensi/` | `Geo` (4.4), `JadwalSesi` (sesi yang berlaku untuk pengguna pada tanggal tertentu + keadaan jendela), `LayananPresensi::catat()` (validasi 4.3), **`StatusKehadiran`** (urutan b, satu-satunya tempat aturan status), `RekapKehadiran` (4.5, memakai `StatusKehadiran`), `LayananKoreksi` (batas H+2, hak akses gedung binaan) |
| `app/Http/Requests/Presensi/` | `PresensiRequest` (lat/lng/akurasi/waktu_perangkat), `KoreksiKehadiranRequest`, `SesiPresensiRequest`, `HariLiburRequest` |
| `Controllers/Web/` | `PresensiController` (hari ini, simpan, riwayat), `PantauPresensiController`, `RekapPresensiController` (+ CSV), `SesiPresensiController`, `HariLiburController` |
| `Controllers/Api/V1/` | `PresensiApiController` (`hari-ini`, simpan, `riwayat`) untuk aplikasi mobile; rekap baca-saja untuk Parent App menyusul |
| `resources/js/Pages/Presensi/` | `Index` (kartu sesi + peta + "Tidak bisa hadir?"), `Riwayat` (kalender bulan + ringkasan), `Pantau`, `Rekap`, `Sesi`, `HariLibur` |
| `resources/js/Components/presensi/` | `kartu-sesi`, `peta-presensi` (Leaflet, reuse dari editor area), `badge-kehadiran`, `lib/geo.ts` (ray casting TS, hanya tampilan) |
| Integrasi modul lain | `IzinRequest`/dialog izin menerima nilai awal dari kartu sesi; `LayananKesehatan` + opsi "beri izin sakit"; tombol "Catat pelanggaran" dari rekap; kartu dasbor siswa ("Presensi hari ini 2/3") & petugas ("Alpa subuh: 4"); menu sidebar "Presensi Saya" (siswa, guru, karyawan) dan "Pantau & Rekap" (petugas) |

Route (web; API dengan path sama di bawah `/api/v1`):

| Method & path | Peran | Nama |
|---|---|---|
| `GET /presensi` | semua yang punya kategori presensi | `presensi.index` |
| `POST /presensi` (`throttle:10,1`) | idem | `presensi.store` |
| `GET /presensi/riwayat` | idem | `presensi.riwayat` |
| `GET /presensi/pantau` | admin, pengelola, musyrif | `presensi.pantau` |
| `PUT /presensi/koreksi` | admin, pengelola, musyrif | `presensi.koreksi` |
| `GET /presensi/rekap`, `/presensi/rekap/ekspor` | admin, pengelola, musyrif | `presensi.rekap` |
| `GET/POST/PUT/DELETE /presensi/sesi`, `/presensi/hari-libur` | admin, pengelola | `presensi.sesi.*`, `presensi.hari-libur.*` |

#### i. Perlu dikonfirmasi ke pengelola asrama / pembimbing

1. **Kebijakan HP siswa.** ✅ *Dikonfirmasi 2026-11-26: siswa boleh memegang HP*, jadi presensi mandiri GPS berlaku dan
   deteksi fake GPS untuk siswa tetap relevan. Catatan asli: Ada pelanggaran "Membawa/menggunakan HP di luar jam", jadi HP siswa dibatasi. Presensi
   mandiri hanya jalan bila **jendela presensi termasuk jam boleh memegang HP**, atau HP dibagikan saat sesi.
   Bila siswa sama sekali tidak memegang HP, presensi siswa harus diambil musyrif (pantau + koreksi), dan
   deteksi fake GPS untuk siswa tidak relevan. Ini memengaruhi ruang lingkup TA (Batasan Masalah).
2. Daftar sesi siswa riil, jam, batas tepat waktu, peruntukan, dan gedung sahnya (sama dengan 7.1).
3. Rumus persentase kehadiran (apakah izin/sakit dikeluarkan dari penyebut) dan apakah `terlambat` dihitung hadir penuh.
4. ✅ Jenis izin `dispensasi` untuk kegiatan resmi (dibuat massal) sudah dibuat.
5. Batas koreksi & izin susulan: H+2 cukup?
6. Apakah alpa langsung menjadi pelanggaran otomatis (usulan: **tidak**, hanya saran dari rekap).

#### j. Urutan pengerjaan (bagian dari Sprint 2 Track A)

| Langkah | Pekerjaan | Selesai bila |
|---|---|---|
| 1 | Migrasi `sesi_presensi` (+ `peruntukan`), `gedung_sesi_presensi`, `hari_libur`, `presensi`, `koreksi_kehadiran`; enum; `config/presensi.php`; seeder sesi contoh (Subuh, Maghrib, Isya, Apel malam putra/putri) | `migrate:fresh --seed` jalan, sesi demo terhubung ke poligon masjid & asrama demo. **Sebagian selesai:** `sesi_presensi` + pivot, `presensi`, enum `Kehadiran`/`KeadaanSesi`, `config/presensi.php`, `SesiPresensiDemoSeeder`, `PresensiDemoSeeder` (riwayat contoh); plus `hari_libur`, `koreksi_kehadiran`, `izin.catatan_kesehatan_id`. **Selesai** |
| 2 | `Geo` + `tests/Unit/GeoTest.php` | Ray casting & haversine lulus (termasuk poligon cekung). **Selesai** (+ jarak ke tepi poligon untuk pesan "±33 m di luar area"; 20 titik uji ala Hakim dkk.) |
| 3 | `JadwalSesi` + `StatusKehadiran` + unit/feature test **semua baris tabel b & f** (pakai `travelTo()`) | Urutan status benar untuk tiap kasus khusus. **Selesai** untuk presensi → izin/sakit → belum → alpa (izin keluar baru berlaku sejak keluar, kembali lebih awal, terlambat kembali, izin diajukan/ditolak, izin susulan, penempatan kamar per tanggal). Koreksi petugas & hari libur menyusul langkah 6–7 |
| 4 | `LayananPresensi::catat()` + `PresensiRequest` + controller Web & API + test P01–P03, P05 | Presensi di dalam area diterima, di luar area/jam ditolak, ganda ditolak. **Selesai** (`tests/Feature/Presensi/PresensiTest.php`) |
| 5 | Halaman `Presensi/Index` (kartu sesi, GPS, peta, galat GPS, "Tidak bisa hadir?") + `Riwayat` | Presensi berhasil dari HP lewat HTTPS (P04 diuji manual). **Kode selesai** (riwayat bulanan ada di halaman yang sama, kartu diperbarui tiap menit); uji di HP belum |
| 6 | CRUD sesi & hari libur (halaman + test hak akses) | Pengelola bisa mengatur sesi tanpa ubah kode. **Sesi selesai** (halaman, API, cek bentrok, `JadwalSesi`, kartu dasbor, test); hari libur **selesai** (`Presensi/HariLibur`). Sesi & gedung yang sudah punya presensi tidak bisa dihapus (cukup dinonaktifkan) |
| 7 | `Pantau` (polling) + koreksi manual + batas H+2 + test hak akses gedung binaan | Musyrif melihat siswa binaan saja; koreksi tercatat dengan alasan & petugas. **Selesai** (`Presensi/Pantau`, polling 30 detik, koreksi H+2, `OperasionalPresensiTest`) |
| 8 | Integrasi: izin dari kartu sesi, "beri izin sakit" dari kesehatan, kartu dasbor, menu sidebar | Alur sakit/izin end-to-end mengubah status tanpa input ganda. **Sebagian selesai:** "Tidak bisa hadir?" (sakit / izin keluar / izin pulang) dari kartu sesi, kartu dasbor + tombol Presensi, menu "Presensi Saya"; "beri izin sakit" dari Kesehatan, kartu presensi siswa di dasbor petugas, batas izin susulan H+2. **Selesai** |
| 9 | `RekapKehadiran` + halaman rekap + CSV + tombol "Catat pelanggaran" | Rekap per siswa & matriks harian cocok dengan `StatusKehadiran`. **Selesai** (rekap per orang + matriks harian + daftar alpa, CSV, tombol "Catat pelanggaran"; API baca-saja Parent App `GET /api/v1/integrasi/presensi` dengan token aplikasi) |
| 10 | Uji black box di HP (P01–P05) + catat hasil untuk Bab IV | Tabel hasil uji terisi |

---

## 5. Urutan pengerjaan

### Fase 0: Setup (selesai)

```bash
# boarding/ (Laravel + Inertia + React, juga REST API /api/v1)
cd d:/apk/laragon/www/TA/boarding
composer install && npm install
cp .env.example .env && php artisan key:generate
# .env: DB_DATABASE=siboard, APP_TIMEZONE=Asia/Jakarta, MDM_DRIVER=fake (tanpa server Master Data)
php artisan migrate --seed
composer dev                           # Laravel + Vite → http://localhost:8000
```

Selesai bila: login jalan di `localhost:8000`, `composer test`, `composer test:frontend`, dan `npm run build`
lulus, dan git repo sudah diinisialisasi di `boarding/`.

### Track A: presensi (mengikuti Tabel 3.4 proposal)

| Sprint | Pekerjaan | Selesai bila |
|---|---|---|
| **1. Perancangan** | ERD final, enum, migrasi semua tabel Bagian 3.2 & 4.2, role + middleware + sidebar per role, seeder (akun demo per role, gedung + poligon contoh, sesi contoh), product backlog | `migrate:fresh --seed` jalan, tiap role melihat menu yang benar |
| **2. Presensi dasar** | Master pengguna & gedung, **editor poligon**, CRUD sesi & hari libur, `Geo` + unit test, `PresensiService`, halaman presensi (GPS + peta), riwayat saya, rekap kehadiran + ekspor CSV | P01–P05 lulus di test, presensi berhasil dari HP lewat HTTPS |
| **3. Data sintetis & preprocessing** | `ml-service/`: `generate_synthetic.py`, `features.py` + pytest | CSV sintetis berlabel, tabel fitur sesuai contoh, test ddof/eps/data_kurang lulus |
| **4. Pelatihan & evaluasi awal** | `train.py`, notebook Colab, pemilihan contamination, eksperimen mentah vs log10, sensitivitas ε | `model/*.joblib`, `metadata.json`, `laporan.json`, grafik Bab IV |
| **5. Integrasi** | FastAPI `/v1/deteksi` + token, `AnomaliClient`, command & schedule, upsert hasil, `TitipAbsenDetector`, `riwayat_deteksi`, ekspor dataset | D01–D05 lulus, batch Senin 00.01 berjalan sendiri lewat `schedule:work` |
| **6. Dasbor** | Halaman anomali (daftar, detail + peta, scatter), titip absen, tinjauan, riwayat batch, halaman model, dasbor ringkas per role | R01–R03 lulus |
| **7. Pengujian & perbaikan** | Black box di HP, metrik di data uji, perbaikan, Dockerfile `ml-service` (+ compose opsional) | Tabel hasil uji P/D/R + metrik lengkap untuk Bab IV |
| Bulan ke-2 operasional | Kumpulkan data riil 1 bulan → tinjauan manual (termasuk sampel acak) → ekspor → retraining → evaluasi data riil | Model versi riil terpasang, metrik data riil tercatat |

### Track B: modul asrama lain (jika dikerjakan Nabil)

Kerjakan setelah Sprint 2, sambil menunggu eksperimen ML di Sprint 3–4:

1. Kamar & penghuni (M1): dibutuhkan rekap siswa.
2. Perizinan (M3): dibutuhkan status `izin` di rekap.
3. Pelanggaran & pembinaan (M4).
4. Kunjungan (M6), kesehatan (M7).
5. Monitoring siswa (M8), pengumuman (M9).

Tiap modul: migrasi → model + policy → controller + form request → halaman (data-table + dialog form shadcn) → feature test CRUD & hak akses.

---

## 6. Risiko & hal di proposal yang perlu direvisi

| # | Temuan | Dampak | Usulan |
|---|---|---|---|
| R1 | Proposal menulis **Next.js** (Sub-bab 2.8.2, 2.8.3, 2.8.6, 2.8.7, 2.8.8, Tabel 3.3, 3.3, 3.4.2, 3.4.3), sedangkan implementasi memakai **React.js SPA (Vite)** | Teks tidak sesuai sistem yang dibangun | Ganti 2.8.6 menjadi "React.js". Arsitektur menjadi tiga layanan yang berkomunikasi lewat REST/JSON: frontend React, REST API Laravel (Sanctum), dan FastAPI |
| R2 | Tabel 3.4 Sprint 2 menulis "geofencing dengan formula haversine", padahal Batasan b dan 2.2.3 memakai **poligon + ray casting**. Haversine dipakai untuk titip absen | Inkonsistensi metodologi | Revisi Sprint 2 menjadi "geofencing poligon (ray casting)" |
| R3 | Contoh angka Tabel 2.2 / Sub-bab 3.5.2 tidak realistis. Variansi 0,0021 derajat² berarti simpangan ≈ 5 km (di luar lahan), dan 0,0000002 berarti ≈ 50 m. Kesimpulan "U001 (3,30) mencurigakan" juga terbalik terhadap logika fitur | Penguji bisa mempertanyakan | Pakai angka realistis: jitter σ 3 m → f ≈ 0,86; 5 m → 1,31; 10 m → 1,91; koordinat identik → −3 |
| R4 | 100 pengguna × 4 minggu ≈ 400 baris fitur, 3% anomali ≈ 3–12 baris. Split 10% validasi bisa berisi **0–1 anomali**, sehingga pemilihan contamination berdasarkan F1 tidak bermakna | Evaluasi tidak stabil | Perbanyak minggu atau pengguna sintetis (mis. 100 pengguna × 16 minggu ≈ 1.600 baris, ≥ 40 baris anomali) atau pilih contamination dengan stratified k-fold |
| R5 | Label data riil hanya dari data yang **ditandai sistem** (3.1.2). Itu cukup untuk precision, tapi **recall tidak bisa dihitung** karena false negative tidak pernah diperiksa | Evaluasi data riil timpang | Tinjau juga sampel acak baris berlabel normal (kolom `sampel_acak`) |
| R6 | Variansi per pengguna per minggu tercampur **perpindahan antargedung** (siswa presensi di masjid & asrama). Variansinya lebih mencerminkan jarak antargedung daripada jitter, dan pemalsu yang memakai dua titik palsu lolos | Fitur kurang tajam | Diskusikan dengan pembimbing: hitung variansi dalam-gedung (simpangan terhadap rata-rata tiap gedung) sebagai eksperimen tambahan. `gedung_id` sudah tersimpan di presensi |
| R7 | Di asrama banyak siswa presensi **bersamaan di titik yang sama** (apel). Ambang 3 m / 60 detik bisa menandai hampir semua pasangan | Banyak false positive titip absen | Ambang dibuat konfigurasi, dikalibrasi dengan data riil, ditambah frekuensi pasangan per minggu |
| R8 | Laptop/HP di dalam ruangan bisa memakai posisi WiFi yang mengembalikan **koordinat identik** berulang kali → terbaca seperti fake GPS | False positive fake GPS | `maximumAge: 0`, simpan `akurasi`, tampilkan akurasi di detail anomali, catat di keterbatasan penelitian |
| R9 | Pengguna dengan 1–2 presensi seminggu selalu bervariansi ≈ 0 | False positive | Label `data_kurang`, tidak dinilai model (minimal 3 presensi) |
| R10 | Sub-bab 3.8 menulis empat bulan, Tabel 3.8 berisi lima bulan | Inkonsistensi kecil | Samakan |
| R11 | Overlap presensi boarding H vs K2 (gap no. 3) | Pekerjaan ganda / konflik data | Sepakati pemilik data (usulan di 2.3) |

---

## 7. Hal yang perlu dikonfirmasi

1. Daftar sesi riil dan jamnya: guru/karyawan (masuk, pulang) dan siswa asrama (subuh, maghrib, apel malam, dst.).
2. Gedung yang ada di lahan yayasan dan siapa yang memetakan poligonnya di lokasi.
3. Pemilik data presensi siswa asrama: H (Nabil) atau K2 (Athaya). Ke dosen & Athaya.
4. Apakah modul asrama non-presensi (Bagian 3) dibangun Nabil atau cukup skeleton untuk K2.
5. R3, R4, R5, R6: perlu disetujui pembimbing karena mengubah teks atau metodologi proposal.
6. **Kebijakan HP siswa asrama** dan poin lain di 4.14 i: menentukan apakah presensi mandiri siswa (dan deteksi
   fake GPS untuk siswa) bisa dijalankan.
