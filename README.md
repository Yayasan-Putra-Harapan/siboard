# SiBoard: aplikasi asrama (Laravel + Inertia + React)

Aplikasi sistem asrama Yayasan Putra Harapan, memakai pola yang sama dengan Master Data yayasan:

| Lapisan | Lokasi | Untuk |
|---|---|---|
| Antarmuka web | `routes/web.php` → `app/Http/Controllers/Web` → `resources/js/Pages` (Inertia + React) | petugas asrama & siswa di browser (sesi login) |
| REST API v1 | `routes/api.php` → `app/Http/Controllers/Api/V1` (JSON, token Sanctum) | aplikasi mobile, Parent App, sistem lain |
| Logika bisnis | `app/Services` + validasi `app/Http/Requests` | dipakai **bersama** kedua lapisan di atas |

Controller Web dan API sama-sama tipis: validasi lewat FormRequest, kerjakan lewat Service, lalu
terjemahkan hasilnya (props + toast untuk web, JSON untuk API). Aturan baru cukup ditulis sekali di Service.

| | |
|---|---|
| Framework | Laravel `^13.17`, Inertia `^3.3` (`@inertiajs/react` ^3.7), Ziggy 2, Sanctum 4 |
| Frontend | React 19.2, TypeScript, shadcn/ui (new-york), Tailwind 4, Leaflet, Vite 8 |
| Basis data | MySQL 8.4: `siboard`, test di `siboard_test` |
| Kualitas | PHPUnit, PHPStan level 7 (Larastan), Pint; frontend: tsc, oxlint, Prettier |

## Menjalankan

```bash
composer install && npm install
cp .env.example .env && php artisan key:generate
# buat database: CREATE DATABASE siboard; CREATE DATABASE siboard_test;
php artisan migrate --seed
composer dev                      # php artisan serve + Vite (hot reload) → http://localhost:8000
```

Tanpa hot reload: `npm run build` sekali, lalu `php artisan serve`.

Database yang sudah berisi dan hanya butuh tabel baru: `php artisan migrate`.

### Data demo

`migrate --seed` (atau `migrate:fresh --seed` untuk mengulang dari nol) menjalankan `AsramaDemoSeeder`.
Semua data dibuat lewat Service aplikasi, jadi selalu lolos aturan bisnis yang berlaku, dan waktunya
relatif terhadap saat seed sehingga selalu tampak baru. Di produksi seeder demo ditolak.

| Seeder | Isi |
|---|---|
| `AdminSeeder` | admin lokal `admin@siboard.test` (satu-satunya akun lokal) |
| `MasterDataDemoSeeder` | siswa, pegawai, dan bangunan lewat **sinkronisasi fixture** Master Data (apa pun `MDM_DRIVER`-nya); Hasan Basri dinaikkan menjadi pengelola |
| `GedungKamarDemoSeeder` | masjid & kantor lokal, area asrama, musyrif binaan, 4 kamar per asrama, penempatan (2 siswa per jenis kelamin sengaja belum punya kamar, 1 siswa pernah pindah kamar) |
| `SesiPresensiDemoSeeder` | Subuh, Kajian Ahad Pagi, Maghrib, Isya, Apel Malam putra/putri + hari libur (pulang bulanan bulan lalu, libur akhir semester) |
| `AktivitasAsramaDemoSeeder` | izin di semua status & jenis (foto bukti terlampir), dispensasi massal, kesehatan + izin sakit, pelanggaran + pembinaan, kunjungan, pengumuman (termasuk draf) |
| `PresensiDemoSeeder` | riwayat presensi sejak awal bulan lalu sampai saat seed (sesi yang sedang dibuka sebagian masih "belum"), 3 koreksi contoh |

Presensi contoh bisa ditambahkan ke database yang sudah berisi tanpa menghapus data lain (keduanya aman diulang):

```bash
php artisan db:seed --class=SesiPresensiDemoSeeder
php artisan db:seed --class=PresensiDemoSeeder
```

Foto bukti izin demo tersimpan di `storage/app/private/izin-bukti` seperti unggahan biasa.

## Mencoba presensi GPS

Halaman **Presensi Saya** (`/presensi`) khusus **siswa asrama**. Guru, karyawan, musyrif, dan pengelola
presensi datang/pulang lewat aplikasi Presensi Pegawai (terpisah), jadi tidak punya kategori presensi di
SiBoard. Tombol **Presensi** hanya muncul saat sesi sedang dibuka menurut jam server.

- **Di laptop** (`http://localhost:8000` dianggap aman oleh browser): lokasi laptop biasanya meleset jauh.
  Pakai Chrome DevTools → ⋮ → More tools → **Sensors** → Location → isi lat/lng di dalam area, mis. masjid demo
  `-7.42435, 109.2302`.
- **Di HP**: browser hanya memberi GPS lewat **https**. Pakai tunnel, mis. `cloudflared tunnel --url
  http://localhost:8000` atau `ngrok http 8000`, lalu buka alamat https-nya.
- Poligon demo ada di sekitar `ASRAMA_PETA_LAT/LNG` (contoh, bukan lahan yayasan). Untuk mencoba di lokasimu
  sendiri, gambar ulang area gedung lewat **Gedung & Area** (ada tombol "Tambah titik dari GPS"), atau isi
  `ASRAMA_PETA_LAT/LNG` dengan lokasimu sebelum `migrate:fresh --seed`.
- Pengujian otomatis P01–P03 & P05 ada di `tests/Feature/Presensi/PresensiTest.php`; P04 (izin lokasi
  ditolak browser) diuji manual di HP.

Variabel `.env` yang penting:

| Variabel | Fungsi |
|---|---|
| `FRONTEND_URLS` | Origin aplikasi **lain** yang boleh memanggil REST API dari browser (CORS). Antarmuka SiBoard sendiri satu origin, tidak perlu didaftarkan. |
| `SANCTUM_EXPIRATION` | Masa berlaku token dalam menit (bawaan 10080 = 7 hari). |
| `APP_TIMEZONE` | `Asia/Jakarta`; semua waktu dikirim dengan offset zona ini. |
| `ASRAMA_PETA_LAT/LNG/ZOOM` | Titik tengah peta editor area (bila gedung belum punya poligon) dan poligon contoh di seeder demo. |
| `PRESENSI_AKURASI_MAKS_METER` | Tolak presensi dengan akurasi GPS lebih buruk dari nilai ini (meter). Kosong = tidak dibatasi. |
| `PRESENSI_BATAS_KOREKSI_HARI` | Musyrif mengoreksi kehadiran, dan siswa/musyrif mengajukan izin susulan, paling lambat H+n (bawaan 2). Admin & pengelola tanpa batas. |
| `PRESENSI_RIWAYAT_MAKS_BULAN` | Seberapa jauh ke belakang riwayat presensi bisa dibuka (bawaan 12 bulan). |
| `MDM_*` | Integrasi Master Data, lihat [Integrasi Master Data](#integrasi-master-data). |

Akun demo (kata sandi `password`). Selain admin, semuanya berasal dari fixture Master Data, jadi butuh
`MDM_DRIVER=fake` di `.env` untuk masuk tanpa server Master Data (dengan `MDM_DRIVER=http` login
diperiksa server Master Data, yang tidak mengenal kata sandi fixture):

| Peran | Login (email atau username) | Yang bisa dicoba |
|---|---|---|
| Admin (akun lokal) | `admin@siboard.test` | semua menu, pengguna & sinkronisasi |
| Pengelola | `hasan.basri@putraharapan.sch.id` / NUPTK `3456789012345678` | semua siswa, dispensasi, rekap, koreksi tanpa batas H+2 |
| Musyrif putra | `ahmad.fauzi@putraharapan.sch.id` / NIP `198703152015041001` | izin menunggu & terlambat kembali, pelanggaran, kunjungan sore ini |
| Musyrif putri | `siti.aminah@putraharapan.sch.id` | siswa sakit (izin sakit berjalan), izin disetujui untuk besok |
| Guru | `rahmat.hidayat@putraharapan.sch.id` | dasbor & pengumuman untuk guru (presensi pegawai ada di aplikasi Presensi Pegawai) |
| Siswa putra | NISN `0091234501` (Muhammad Rizki) | presensi, riwayat, izin pulang yang sedang diajukan |
| Siswa putri | NISN `0091234517` (Aisyah Putri) | izin keluar ke klinik yang sudah kembali |

Pegawai di luar unit Boarding (mis. Budi Santoso, guru SMA) tidak tersalin dengan cakupan bawaan
`MDM_UNIT_KARYAWAN=BOARDING`, jadi tidak bisa login.

## Pemeriksaan

```bash
composer test            # Pint --test, PHPStan, PHPUnit (REST API + halaman Inertia)
composer test:frontend   # Prettier, oxlint, tsc
npm run build            # aset produksi → public/build
```

## Antarmuka web (Inertia)

| | |
|---|---|
| Halaman | `resources/js/Pages/<Modul>/<Halaman>.tsx`, nama sama dengan `Inertia::render('Asrama/Izin', ...)` |
| Props bersama | `auth.user` (akun + `can` untuk menu), `referensi` (enum, dikirim sekali per sesi lewat `shareOnce`) |
| Layout & breadcrumb | dipasang otomatis per halaman di `resources/js/lib/layout.tsx` (sidebar tidak dirender ulang) |
| Rute & aksi | `route()` Ziggy; `lib/rute.ts` (alamat halaman), `lib/endpoint.ts` (aksi tulis untuk `useForm().submit`) |
| Filter & paginasi | query string URL (`hooks/use-filter.ts` → `router.get`), dibaca controller Web |
| Notifikasi | controller memanggil `Inertia::flash('toast', ...)`; `app.tsx` menampilkannya lewat sonner |
| Galat | 403/404/500/503 → halaman `Galat`; aksi tulis yang ditolak → kembali + toast; validasi → `errors` di form |

Ziggy hanya mengirim rute web ke browser (`config/ziggy.php` mengecualikan `api.*`).

## Kontrak API

### Autentikasi

```http
POST /api/v1/auth/login
Content-Type: application/json
Accept: application/json

{"login": "0091234501", "password": "password", "perangkat": "web"}
```

```json
{"token": "1|abc…", "token_type": "Bearer", "expires_in_minutes": 10080, "user": {"id": 1, "role": "siswa", "sumber": "master", "terkunci": [...], "can": {…}}}
```

`login` berisi email, NISN (siswa), atau NIP/NUPTK (pegawai). Field lama `email` masih diterima. Akun lokal
diperiksa di SiBoard; akun lain diteruskan ke `/auth/login` Master Data (lihat di bawah). Error kredensial
dikembalikan pada field `login`; 503 bila Master Data tidak bisa dihubungi.

Semua request lain mengirim header `Authorization: Bearer <token>` dan `Accept: application/json`.
`perangkat` adalah nama perangkat yang disimpan pada token (mis. `web`, `android-<model>`), sehingga tiap
perangkat bisa dikeluarkan sendiri-sendiri. Login dibatasi 5 percobaan per menit per identitas+IP.

Token dicabut otomatis saat:
- pengguna logout (hanya token perangkat itu);
- pengguna mengganti kata sandi (semua perangkat lain);
- admin menonaktifkan akun atau me-reset kata sandinya (semua perangkat);
- akun sudah nonaktif: request berikutnya mendapat 401 dan tokennya dihapus.

### Format respons

| Kasus | Isi |
|---|---|
| Resource tunggal | `{"data": {...}}` |
| Daftar | `{"data": [...]}`, ditambah `links` dan `meta` (`current_page`, `last_page`, `per_page`, `total`, `from`, `to`) bila berpaginasi |
| Aksi yang mengubah data | `{"message": "Teks untuk pengguna", "data": {...}}` (`data` opsional); membuat data mengembalikan 201 |
| Validasi | 422 `{"message": "...", "errors": {"field": ["pesan"]}}` |
| Error lain | 401 (belum login / token kedaluwarsa), 403 (tidak berhak), 404, 409 (konflik, mis. menghapus data yang punya riwayat), 429 (terlalu sering): `{"message": "..."}` |

Format waktu: tanggal `YYYY-MM-DD`; tanggal & jam ISO 8601 dengan offset sekolah, mis.
`2026-11-25T08:00:00+07:00`. Klien boleh mengirim tanggal & jam sebagai `YYYY-MM-DDTHH:mm` (dibaca sebagai
waktu Asia/Jakarta).

Daftar berpaginasi menerima `page` dan `per_page` (maks. 100).

### Endpoint

Singkatan peran: **A** admin, **P** pengelola, **M** musyrif, **S** siswa, **semua** = setiap pengguna yang
login. Musyrif hanya melihat siswa di gedung binaannya; siswa hanya melihat datanya sendiri.

| Metode & path | Peran | Catatan |
|---|---|---|
| `POST auth/login` | publik | lihat di atas |
| `GET auth/me` | semua | data akun + `can` (hak akses menu) |
| `GET auth/profil-master` | semua | detail akun sendiri dari API Master Data (unit, kontak, orang tua); `status` = ada / lokal / tidak_ditemukan / gagal |
| `POST auth/logout` | semua | mencabut token saat ini |
| `PUT auth/profil` | semua | `name`, `email`, `no_hp`; kolom di `terkunci` (akun Master Data) ditolak 422 bila diubah |
| `PUT auth/password` | semua | `kata_sandi_lama`, `password`, `password_confirmation`; akun Master Data → 409 |
| `GET referensi` | semua | nilai enum untuk isian pilihan (peran, jenis izin, status, status Master Data, …) |
| `GET dasbor` | semua | ringkasan sesuai peran (`petugas` / `siswa`, null bila tidak relevan) + `presensi.saya` (jadwal sendiri) / `presensi.semua` (A P) |
| `GET presensi/hari-ini` | berkategori | kartu sesi wajib hari ini: `keadaan` (`belum_dibuka`, `dibuka`, `ditutup`), `status` kehadiran, `presensi`, `izin`, `area` (poligon), `bisa_presensi`. "Berkategori" = akun dengan kategori presensi (siswa, guru, karyawan, musyrif); lainnya 403 |
| `POST presensi` | berkategori | `sesi_presensi_id`, `latitude`, `longitude`, `akurasi`, `waktu_perangkat`. 201 tercatat; ditolak dengan `message`: 403 bukan pesertanya, 422 di luar jam / di luar area / akurasi buruk, 409 sudah presensi / area belum diatur. `throttle:10,1` |
| `GET presensi/riwayat` | berkategori | `?bulan=YYYY-MM`: status per sesi per tanggal + `ringkasan` (jumlah per status, `persen` = hadir ÷ (wajib − izin − sakit)) |
| `GET/POST pengguna`, `GET/PUT/DELETE pengguna/{id}` | A | filter `q`, `role`, `status`, `sumber` (`master`\|`lokal`). POST hanya akun lokal non-siswa. Akun Master Data: PUT hanya `role`, `kategori` (dan `no_hp` siswa), DELETE → 409 |
| `GET sinkronisasi` | A | 20 riwayat terakhir + `meta` (sumber, server, jadwal, sedang berjalan, jumlah akun) |
| `POST sinkronisasi` | A | jalankan sekarang; `bagian[]` = `pengguna`, `gedung` (bawaan keduanya). 200 berhasil, 503 Master Data gagal, 409 sedang berjalan |
| `GET/POST gedung`, `GET/PUT/DELETE gedung/{id}` | A P | `musyrif_ids[]` untuk gedung asrama. Gedung Master Data: `kode` & `nama` terkunci, DELETE → 409 |
| `PUT gedung/{id}/area` | A P | `poligon: [[lat, lng], …]`, minimal 3 titik, tidak boleh berpotongan sendiri |
| `GET kamar`, `GET kamar/{id}` | A P M | filter `gedung_id`; detail berisi `penghuni_aktif` dan `riwayat` |
| `POST kamar`, `PUT/DELETE kamar/{id}` | A P | |
| `POST kamar/{id}/penghuni` | A P | tempatkan siswa: `user_id`, `no_kasur`, `tanggal_masuk` |
| `PATCH penghuni/{id}/pindah` | A P | `kamar_tujuan_id`, `tanggal`, `no_kasur` |
| `PATCH penghuni/{id}/keluar` | A P | `tanggal_keluar`, `alasan_keluar` |
| `GET siswa` | A P M | monitoring; filter `q`, `gedung_id`, `kondisi` (`semua`, `belum-kamar`, `sedang-keluar`, `sakit`) |
| `GET siswa/{id}` | A P M S | profil 360° (kamar, izin, pelanggaran, kesehatan, kunjungan) + `master` (detail dari API Master Data) |
| `GET izin` | A P M S | `tab` = `menunggu` (bawaan) \| `aktif` \| `terlambat` \| `riwayat` \| `semua`; respons berisi `jumlah` per tab |
| `POST izin` | A P M S | petugas mengirim `siswa_id` (langsung disetujui); siswa mengajukan untuk dirinya sendiri. Wajib: `jenis`, `alasan`, `tujuan`, `mulai`, `rencana_kembali`, dan `penjemput` (izin pulang). `multipart/form-data` dengan `bukti` (foto JPG/PNG/WEBP ≤ 5 MB) **wajib** |
| `POST izin/dispensasi` | A P M | dispensasi massal kegiatan resmi: `siswa_ids[]`, `alasan` (kegiatan), `tujuan` (tempat), `mulai`, `rencana_kembali`, `bukti` (surat tugas). Langsung disetujui, satu kode `kelompok`; siswa yang masih punya izin berjalan dilewati. Dibatalkan per siswa lewat `PATCH izin/{id}/batalkan` |
| `GET izin/{id}/bukti` | A P M S | file foto (disk privat); siswa pemilik & petugas yang boleh melihat siswanya. URL-nya ada di `bukti_url` |
| `POST izin/{id}` | A P M S | ubah izin yang masih `diajukan` (selain itu 409): `jenis`, `alasan`, `tujuan`, `penjemput`, `mulai`, `rencana_kembali`, `bukti` (opsional bila sudah ada foto). Foto tersimpan di `storage/app/private/izin-bukti` (ikut dicadangkan; `upload_max_filesize` & `client_max_body_size` server ≥ 6 MB) |
| `PATCH izin/{id}/{aksi}` | A P M S | `aksi` ∈ `setujui`, `tolak`, `batalkan`, `keluar`, `kembali`; aksi yang boleh tercantum di field `aksi` tiap item |
| `GET/POST kategori-pelanggaran`, `PUT/DELETE kategori-pelanggaran/{id}` | A P | |
| `GET pelanggaran`, `GET pelanggaran/poin-tertinggi` | A P M | filter `q`, `tingkat`, `status`, `dari`, `sampai` |
| `POST pelanggaran` | A P M | |
| `GET pelanggaran/{id}` | A P M S | `meta.total_poin_siswa`, `meta.boleh_membina` |
| `DELETE pelanggaran/{id}` | A P | |
| `POST pelanggaran/{id}/pembinaan` | A P M | tindak lanjut + `status_pembinaan` |
| `GET/POST kunjungan`, `PUT kunjungan/{id}` | A P M | `tab` = `hari-ini` \| `mendatang` \| `berlangsung` \| `riwayat`, ditambah `jumlah` |
| `PATCH kunjungan/{id}/{aksi}` | A P M | `check-in`, `check-out`, `batal` |
| `GET/POST kesehatan`, `PUT kesehatan/{id}` | A P M | `status` = `aktif` (bawaan: belum sembuh) \| `semua` \| status tertentu |
| `GET/POST pengumuman`, `PUT/DELETE pengumuman/{id}` | A P | `target_role[]` kosong = semua orang |
| `GET/POST presensi/sesi`, `PUT/DELETE presensi/sesi/{id}` | A P | `nama`, `kategori[]`, `hari[]` (1 = Senin … 7 = Minggu), `jam_mulai`, `jam_selesai`, `batas_tepat_waktu` (opsional), `peruntukan` (L/P, khusus sesi siswa), `gedung_ids[]`, `is_active`. Sesi aktif yang bentrok (kelompok + hari sama, jam beririsan, peruntukan tidak saling meniadakan) → 422 |
| `GET presensi/pantau` | A P M | `?tanggal=YYYY-MM-DD&sesi={id}`: peserta wajib satu sesi + status, presensi, izin, koreksi; `ringkasan` per status. Musyrif: siswa binaan & sesi siswa |
| `PUT presensi/koreksi`, `DELETE presensi/koreksi/{id}` | A P M | koreksi manual `user_id`, `sesi_presensi_id`, `tanggal`, `status` (hadir/izin/sakit/alpa), `alasan`. Musyrif: siswa binaan, paling lambat H+2 (`PRESENSI_BATAS_KOREKSI_HARI`); guru/karyawan hanya A P |
| `GET presensi/rekap` | A P M | `?dari&sampai` (maks. 31 hari), `kategori` (selain siswa: A P), `gedung_id`, `q`, `urut` = `persen`\|`alpa`\|`nama`. Tiap baris berisi `harian` (status per sesi per tanggal) untuk matriks, plus `tanggal[]` & `sesi{}`. Web juga punya `/presensi/rekap/ekspor` (CSV `;`) |
| `GET/POST presensi/hari-libur`, `PUT/DELETE presensi/hari-libur/{id}` | A P | `mulai`, `selesai`, `keterangan`, `kategori[]`. Sesi kategori itu pada rentangnya tidak wajib |
| `GET opsi/gedung-presensi` | A P | semua gedung + `punya_area` & `is_active` untuk pilihan lokasi sesi |
| `GET opsi/siswa`, `opsi/gedung-asrama`, `opsi/kategori-pelanggaran` | A P M | `{"data": [{"value", "label"}]}` untuk isian pilihan |
| `GET opsi/siswa-tanpa-kamar`, `opsi/kamar-tersedia`, `opsi/musyrif` | A P | `?peruntukan=L\|P`, `?kecuali=<kamar_id>` |

Daftar lengkap beserta controller: `php artisan route:list --path=api`.

## Integrasi untuk aplikasi lain

Aplikasi yayasan lain memanggil `/api/v1/integrasi/*` dengan **token aplikasi** (bukan akun SiBoard):
`Authorization: Bearer <token>`. Token dibuat admin SiBoard, misalnya `php -r "echo bin2hex(random_bytes(32));"`,
lalu diisi di `.env` dan diberikan ke tim aplikasi itu. Token kosong = integrasi mati (503); salah = 401.
Saat ganti token, isi keduanya dipisah koma sampai aplikasi lain selesai memakai token baru.

| Endpoint | Token | Isi |
|---|---|---|
| `GET integrasi/presensi?nisn=…` atau `?master_siswa_id=…`, opsional `&bulan=YYYY-MM` | `PARENT_APP_TOKEN` | Untuk **Parent App** (orang tua): identitas & kamar siswa, sesi hari ini beserta status, riwayat sebulan + persentase. **Tanpa** koordinat GPS, akurasi, poligon, user agent, atau catatan petugas. Parent App yang memastikan orang tua hanya melihat anaknya sendiri. Batas 120 permintaan/menit |

## Integrasi Master Data

Data induk yayasan (siswa, guru/karyawan, unit, bangunan) dimiliki **Master Data (MDM)** di
`mdm.putraharapan.my.id`. Sesuai standar komunikasi antar-sistem di `DEPLOYMENT.md` Master Data, SiBoard
tidak membuat data induk sendiri. Data Master Data dibagi dua (kesepakatan dengan tim Master Data, 2026-12-03):

| Jenis data | Cara | Contoh |
|---|---|---|
| Dipakai untuk mencari, memfilter, mengurutkan, atau aturan SiBoard | **Disalin ringkas** ke tabel cermin baca-saja, ditimpa setiap sinkronisasi | key Master Data, nama, NISN/NIP, jenis kelamin, status |
| Hanya ditampilkan | **Tidak disalin.** Diambil dari API berdasarkan key saat halaman dibuka (`ProfilMasterPengguna`) | unit, nomor HP, email pegawai, tempat/tanggal lahir, orang tua/wali |

```
Master Data ── GET /users, GET /bangunan ──▶ php artisan master:sinkron ──▶ users & gedung (cermin ringkas)
            ── GET /siswa/{id}, /karyawan/{id} ─▶ profil siswa & profil sendiri (deferred prop, tidak disimpan)
            ◀─ POST /auth/login ──────────── login SiBoard (akun Master Data)
```

Kenapa sebagian tetap disalin: izin, pelanggaran, penghuni kamar, dsb. memakai foreign key ke `users`;
pencarian nama/NISN dan urutan nama butuh SQL; sesi presensi putra/putri memfilter jenis kelamin; SiBoard
tetap jalan saat Master Data mati; dan riwayat siswa yang sudah lulus tetap punya nama. Bila Master Data
mati, kartu detail di halaman profil hanya menampilkan pesan; halaman lain tidak terpengaruh.

### Siapa pemilik kolom

| Tabel | Dikelola Master Data (disalin, tidak bisa diubah di SiBoard) | Dikelola SiBoard |
|---|---|---|
| `users` (akun `master_user_id` terisi) | disalin: `master_*_id`, `name`, `nomor_induk` (NISN / NIP / NUPTK), `jenis_kelamin`, `is_active` + `status_master`. Tidak disimpan (NULL): `email`, `no_hp`, kata sandi. Disalin juga `peran_master` (peran turunan Master Data) | `role` hanya untuk **pengelola/admin** (siswa, guru, karyawan, musyrif mengikuti Master Data), `kategori` |
| `gedung` (`master_bangunan_id` terisi) | disalin: `kode`, `nama` (unit hanya dipakai menentukan cakupan), dan `poligon` bila bangunannya punya `area` di Master Data (`area_dari_master = true`) | `jenis`, `peruntukan`, musyrif, kamar, `is_active`; `poligon` selama area di Master Data masih kosong |
| kamar, penghuni, izin, pelanggaran, kunjungan, kesehatan, pengumuman | – | semuanya |

Akun/gedung dengan ID master `NULL` adalah data **lokal**: admin TI, petugas yang tidak tercatat di Master
Data, gedung seperti masjid. Akun lokal menyimpan email & nomor HP-nya sendiri dan login dengan email.
Akun lokal tidak boleh berperan siswa; siswa wajib berasal dari Master Data.

### Aturan sinkronisasi

| Kondisi di Master Data | Hasil di SiBoard |
|---|---|
| Siswa unit `MDM_UNIT_SISWA` (bawaan `BOARDING`), pegawai unit `MDM_UNIT_KARYAWAN` (bawaan `BOARDING`: musyrif, pengelola, staf asrama) | disalin; peran awal siswa / guru / karyawan. Hanya siswa yang berkategori presensi |
| Pegawai unit lain (mis. guru SMA) | tidak disalin; yang sudah tersalin menjadi `di_luar_cakupan` (nonaktif) |
| Pegawai dengan beberapa peran (`karyawan.roles`) | **musyrif** bila salah satu perannya `musyrif` (mis. guru yang juga membina asrama), lalu **guru** bila salah satunya `guru`, selain itu **karyawan** (pustakawan, staf, kepala sekolah, ...) |
| Peran pegawai berubah di Master Data (mis. musyrif dicabut, guru jadi staf) | peran SiBoard guru/karyawan/musyrif ikut berubah; bila musyrif dicabut, penugasan gedung binaannya dilepas. **Pengelola & admin** (diberikan admin SiBoard) tidak pernah ditimpa |
| Orang tua, superadmin, operator | dilewati |
| Siswa lulus / mutasi / keluar, akun atau karyawan nonaktif, siswa dihapus | `is_active = false`, `status_master` diisi, kamar otomatis ditutup, semua token dicabut |
| Siswa pindah ke unit lain | `di_luar_cakupan` (nonaktif) |
| Akun tidak lagi dikirim Master Data | `dihapus` (nonaktif); data & riwayat tetap ada |
| Akun lokal dengan email sama | ditautkan (bukan diduplikasi); email, nomor HP, dan kata sandi lokalnya dikosongkan, sejak itu login lewat Master Data |
| Nomor induk bentrok dengan akun lain | dicatat sebagai konflik, akun lain tetap disinkronkan |
| Master Data error, token salah, atau mengirim 0 pengguna | sinkronisasi dicatat gagal, tidak ada data yang diubah |

Bangunan baru masuk sebagai gedung aktif (jenis asrama untuk unit Boarding, sekolah untuk unit lain).
Bangunan yang hilang dari Master Data membuat gedungnya nonaktif; gedung tidak pernah diaktifkan ulang
otomatis.

**Area bangunan (sejak 2026-12-04).** Master Data menyimpan `latitude`/`longitude` (titik penanda) dan
`area` (GeoJSON Polygon RFC 7946, posisi `[lng, lat]`, ring tertutup). Sinkronisasi mengonversi `area`
ke format `gedung.poligon` (`[[lat, lng], …]` tanpa titik penutup); `latitude`/`longitude` tidak disimpan.

| `area` di Master Data | `gedung.poligon` di SiBoard |
|---|---|
| Berisi poligon | Ditimpa area Master Data, `area_dari_master = true`. Editor area SiBoard menjadi baca-saja (tombol "Ubah di Master Data"); `PUT gedung/{id}/area` → 409 |
| `null`, sebelumnya belum pernah dari Master Data | Tidak diubah: area yang digambar di SiBoard tetap dipakai dan masih bisa diedit |
| `null`, sebelumnya dari Master Data (area dihapus di sana) | Ikut dihapus, `area_dari_master = false` |
| Kunci `area` tidak ada (Master Data versi lama, masih `koordinat`) | Tidak disentuh sama sekali |
| Tidak valid (bukan Polygon, < 3 titik, sisi berpotongan, lat/lng tertukar) | Tidak diubah, dicatat sebagai konflik di riwayat sinkronisasi |

### Login

1. Email cocok dengan akun lokal: kata sandi diperiksa di SiBoard.
2. Selain itu: kredensial diteruskan ke `POST /auth/login` Master Data. Bila diterima, akun langsung
   disalin/diperbarui (tidak perlu menunggu sinkronisasi), token Master Data **langsung dicabut**, lalu
   SiBoard membuat sesinya sendiri (antarmuka web) atau token Sanctum (REST API). Kata sandi tidak pernah disimpan di SiBoard.
3. Lewat portal SSO (antarmuka web saja): lihat [Login SSO](#login-sso). Jalur 2 dan 3 sama-sama berakhir di
   `LayananAkun::masuk()`, jadi cakupan, status, dan peran diperiksa dengan cara yang sama.

Akun Master Data tidak bisa mengganti kata sandi dari SiBoard (Master Data belum punya API-nya).

### Konfigurasi

| Variabel | Fungsi |
|---|---|
| `MDM_DRIVER` | `http` (server Master Data) atau `fake` (fixture JSON, untuk lokal/demo; ditolak di produksi) |
| `MDM_API_BASE_URL` | mis. `http://app_master_data/api/v1` (jaringan Docker internal) |
| `MDM_API_TOKEN` | token khusus SiBoard dari admin Master Data (menu **API Tokens**); hanya untuk menarik data |
| `MDM_WEB_URL` | tautan "Buka Master Data" di antarmuka |
| `MDM_UNIT_SISWA`, `MDM_UNIT_KARYAWAN`, `MDM_UNIT_GEDUNG` | cakupan per `kode_unit`, pisahkan koma, kosong = semua |
| `MDM_JADWAL_SINKRON` | cron sinkronisasi otomatis (bawaan `0 1 * * *`) |
| `MDM_FAKE_PASSWORD` | kata sandi semua akun fixture |

### Perintah

```bash
php artisan master:sinkron                    # pengguna + gedung (juga tombol di menu Pengguna)
php artisan master:sinkron --bagian=pengguna
php artisan schedule:work                     # lokal; produksi: cron `* * * * * php artisan schedule:run`
php artisan master:ekspor-fixture             # salin data Master Data dev ke fixture (tanpa NIK/alamat)
```

Riwayat setiap sinkronisasi tersimpan di tabel `sinkronisasi_master`. Fixture ada di
`database/fixtures/master-data` (lihat README di sana); seeder demo memakai fixture ini lewat jalur
sinkronisasi yang sama.

### Permintaan ke tim Master Data

1. **Batasi API data.** Saat ini setiap token, termasuk token siswa hasil `/auth/login`, bisa membaca
   NIK dan data orang tua, dan `DELETE /siswa/{id}` / `DELETE /karyawan/{id}` tidak memeriksa hak akses.
   SiBoard sudah mencabut token pengguna begitu login selesai, tetapi celahnya tetap ada untuk klien lain.
2. Filter `updated_since` di `GET /users` dan `GET /bangunan` agar sinkronisasi tidak selalu menarik semuanya.
3. Endpoint ganti kata sandi untuk akun siswa/pegawai (mis. `PUT /auth/password`) yang bisa dipanggil
   aplikasi satelit.
4. Filter `ids` di `GET /users` (mis. `?ids=1,2,3`) agar detail banyak orang bisa diambil sekaligus.
5. ~~Area bangunan sebagai poligon.~~ Selesai 2026-12-04 (`bangunan.area` GeoJSON Polygon), sudah
   disinkronkan ke `gedung.poligon`.

## Login SSO

Tombol **Masuk dengan Akun Yayasan** memakai portal SSO yayasan (`https://sso.putraharapan.my.id`, repo
`Yayasan-Putra-Harapan/sso`, OpenID Connect). Portal memeriksa kata sandi ke Master Data, jadi SiBoard tidak pernah
menerima kata sandi. Form kata sandi tetap ada untuk akun lokal dan sebagai cadangan bila portal SSO bermasalah.
Tombolnya baru muncul bila `SSO_CLIENT_ID` dan `SSO_CLIENT_SECRET` terisi.

1. `GET /auth/sso`: state, nonce, dan PKCE verifier disimpan di sesi, lalu browser diarahkan ke `/oauth/authorize`.
2. Portal kembali ke `GET /auth/callback?code&state`. State dicocokkan, code ditukar di `/oauth/token` (server-ke-server,
   client secret + `code_verifier`), lalu id_token diverifikasi: tanda tangan RS256 dengan JWKS portal, `iss`, `aud`,
   `exp`, dan `nonce`.
3. `sub` id_token = `users.id` Master Data. Akunnya ditarik dari `GET /users/{id}` (token `MDM_API_TOKEN`) dan disalin
   ke cermin lewat `LayananAkun::masuk()`, sama dengan login form. Bila Master Data mati, akun yang sudah ada di cermin
   tetap boleh masuk karena identitasnya sudah dijamin SSO.
4. Logout akun yang masuk lewat SSO juga mengakhiri sesi portal (`/oauth/logout`); portal lalu kembali ke
   `/auth/callback?state=keluar` → beranda dengan toast, sama seperti logout biasa. Tanpa ini, di HP yang dipakai
   bergantian, tombol SSO berikutnya langsung masuk sebagai pengguna sebelumnya. Penanda "masuk lewat SSO" disimpan di
   sesi, dan juga di kuki `masuk_lewat_sso` bila "Ingat saya" dicentang, karena sesi yang dipulihkan kuki "Ingat saya"
   adalah sesi baru tanpa penanda tadi.

REST API (`POST /api/v1/auth/login`, aplikasi mobile) tetap memakai kata sandi.

**Mendaftarkan SiBoard di portal (sekali, oleh admin SSO):** SiBoard sudah ada di `config/sso.php` repo SSO
(`php artisan sso:clients` membuat client-nya), atau tambahkan lewat Panel Admin SSO > Aplikasi dengan URL
`https://boarding.putraharapan.my.id`. Redirect URI = URL + `/auth/callback`. Lalu **Rotasi Secret** dan salin Client ID
& Secret ke `.env` SiBoard, kemudian `php artisan optimize`.

| Variabel | Fungsi |
|---|---|
| `SSO_BASE_URL` | Alamat portal sekaligus issuer, harus sama persis dengan klaim `iss` |
| `SSO_INTERNAL_URL` | Alamat server-ke-server untuk token & JWKS (mis. `http://app_sso` di jaringan Docker); kosong = `SSO_BASE_URL` |
| `SSO_CLIENT_ID`, `SSO_CLIENT_SECRET` | Dari Panel Admin SSO; kosong = tombol SSO disembunyikan |
| `SSO_REDIRECT_URI` | Kosong = `APP_URL` + `/auth/callback` |

Catatan kontrak portal: id_token tidak membawa header `kid` (dipakai satu-satunya kunci di JWKS) dan `exp`/`iat`
berupa pecahan berisi mikrodetik. Keduanya sudah ditangani `KlienSso`. JWKS diambil ulang sekali bila kunci portal
dirotasi, dan hanya JWKS yang bisa dibaca yang disimpan di cache.

## Deploy

Satu container/aplikasi PHP (PHP-FPM + Nginx, document root `public/`), mengikuti panduan
"Aplikasi 2 s/d 10" di `DEPLOYMENT.md` Master Data.

| Langkah | Catatan |
|---|---|
| `.env` produksi | `APP_ENV=production`, `APP_DEBUG=false`, DB, `MDM_DRIVER=http`, `MDM_API_BASE_URL`, `MDM_API_TOKEN`, `SSO_CLIENT_ID`, `SSO_CLIENT_SECRET` |
| Build aset | `npm ci && npm run build` (saat build image); hasilnya `public/build` |
| Rilis | `php artisan migrate --force && php artisan optimize` |
| Admin pertama (sekali) | isi `ADMIN_AWAL_EMAIL` & `ADMIN_AWAL_PASSWORD` di `.env` (aturan kata sandi produksi: ≥ 12 karakter, huruf besar & kecil, angka, simbol, dan belum pernah bocor menurut Have I Been Pwned), lalu `php artisan db:seed --class=AdminSeeder --force`. Akun Master Data tidak pernah berperan admin, jadi akun lokal ini yang memberi peran pengelola/admin. Setelah itu kosongkan `ADMIN_AWAL_PASSWORD` dan ganti kata sandinya dari menu profil |
| Scheduler | cron `* * * * * php artisan schedule:run` (sinkronisasi Master Data, batch deteksi) |

Aplikasi wajib diakses lewat HTTPS karena presensi memakai `navigator.geolocation`.
Rencana lengkap: [docs/PLAN-IMPLEMENTASI.md](docs/PLAN-IMPLEMENTASI.md). Layanan deteksi anomali ada di `../ml-service`.

## Peta kode

| Bagian | Lokasi |
|---|---|
| Route & kelompok peran | `routes/web.php` (Inertia), `routes/api.php` (REST); pembagian peran sama |
| Logika per modul | `app/Services/Akun`, `Services/Master` (pengguna, gedung), `Services/Asrama` (kamar, izin, pelanggaran, kunjungan, kesehatan, pengumuman, siswa), `Services/Presensi` (sesi, jadwal), `Services/LayananDasbor`, `LayananOpsi`, `Referensi` |
| Sesi presensi | `Services/Presensi/LayananSesiPresensi` (CRUD + cek bentrok), `Services/Presensi/JadwalSesi` (sesi wajib per pengguna per tanggal, sesi yang sedang dibuka), `Models/SesiPresensi` (jendela waktu, tepat waktu), halaman `Presensi/Sesi.tsx` |
| Operasional presensi | `Services/Presensi/PantauPresensi`, `LayananKoreksi`, `RekapKehadiran`, `LayananHariLibur`; izin sakit dari kesehatan di `Services/Asrama/LayananKesehatan`; halaman `Presensi/{Pantau,Rekap,HariLibur}.tsx` |
| Presensi GPS | `Services/Presensi/LayananPresensi` (`catat()` dengan urutan validasi PLAN 4.3, kartu hari ini, riwayat), `Services/Presensi/Geo` (ray casting, haversine), `Services/Presensi/StatusKehadiran` (satu-satunya aturan status: presensi → izin/sakit → belum → alpa), halaman `Presensi/Index.tsx`, `Components/presensi/*`, `hooks/use-lokasi.ts`, `lib/geo.ts` (hanya tampilan) |
| Validasi | `app/Http/Requests/{Akun,Master,Asrama,Presensi}` (dipakai controller Web & API) |
| Controller | `app/Http/Controllers/Web/*` (Inertia), `app/Http/Controllers/Api/V1/*ApiController` (JSON) |
| Hasil aksi & galat | `app/Support/Hasil.php` (pesan + data), `app/Exceptions/AksiDitolak.php` (409/403 → JSON atau toast/halaman Galat) |
| Peran & hak akses | `app/Enums/Role.php`, middleware `EnsureRole`, Gate di `AppServiceProvider`, `User::siswaTerlihat()`, `User::pastikanBolehMelihatSiswa()` |
| Login, sesi & token | `Services/Akun/LayananAkun`, `Web/AkunController` (sesi), `Api/V1/AuthApiController` (token), `EnsureUserIsActive` |
| Login SSO | `config/sso.php`, `Services/Sso/KlienSso` (OIDC: authorize, token, verifikasi id_token, logout), `Web/SsoController`, halaman `Auth/Login.tsx`, tiruan portal `tests/Concerns/TiruSso.php` |
| Props bersama Inertia | `app/Http/Middleware/HandleInertiaRequests.php` |
| Bentuk JSON & props | `app/Http/Resources/*` (format waktu di `Concerns/FormatWaktu`) |
| Gedung & poligon | `Services/Master/LayananGedung`, `app/Support/Poligon.php`, halaman `Master/Gedung/Area.tsx` |
| Kamar & penghuni | `Services/Asrama/LayananKamar` (satu penempatan aktif per siswa dijaga kolom `penghuni_aktif` UNIQUE) |
| Alur izin | `Services/Asrama/LayananIzin`, `Services/Asrama/AlurIzin.php` |
| Master Data | `config/master_data.php`, `app/Services/MasterData/*` (`MasterDataClient` = satu-satunya pintu ke API Master Data; `CerminPengguna`, `CerminGedung`, `Sinkronisasi`, `InfoSinkronisasi`), `app/Console/Commands/*` |
| Fixture & tiruan | `database/fixtures/master-data/*.json`, `tests/Concerns/TiruMasterData.php` |
| Galat web & JSON | `bootstrap/app.php` (`shouldRenderJsonWhen` untuk `api/*`, `respond` untuk halaman Galat/toast) |
| Test | `tests/Feature/Asrama`, `tests/Feature/MasterData`, `tests/Feature/AuthTest.php` (REST API), `tests/Feature/Web` (Inertia) |
