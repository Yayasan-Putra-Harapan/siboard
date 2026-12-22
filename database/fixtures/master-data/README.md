# Fixture Master Data

Tiruan respons API Master Data (MDM) untuk development, demo, test seeder, dan `MDM_DRIVER=fake`.

| Berkas | Meniru | Isi |
|---|---|---|
| `pengguna.json` | `GET /api/v1/users` (UserResource + `unit`, `karyawan`, `siswa`) | 45 akun |
| `bangunan.json` | `GET /api/v1/bangunan` (BangunanResource + `unit`, termasuk `latitude`, `longitude`, `area`) | 8 bangunan, kode sama dengan seeder Master Data. Hanya `GDG-SMA` yang punya `area` (GeoJSON Polygon bentuk L di sekitar titik bawaan `ASRAMA_PETA_*`), contoh area yang dikelola Master Data |
| `siswa.json` | `GET /api/v1/siswa/{id}` (SiswaResource + `unit`, `orang_tua`) | Detail 34 siswa, nama orang tua & nomor HP **fiktif** |

`pengguna.json` dan `bangunan.json` hanya berisi field yang dibaca sinkronisasi (NIK, alamat, dan
orang tua tidak ada). `siswa.json` dipakai halaman profil siswa (diambil saat dibuka, tidak disalin ke
database); tanpa NIK, nomor KK, alamat, dan penghasilan. Bila sebuah siswa tidak ada di `siswa.json`,
detailnya disusun dari `pengguna.json`. Detail pegawai selalu dari `pengguna.json`.

## Kasus yang sengaja ada

| Akun | Kasus | Hasil sinkronisasi di SiBoard |
|---|---|---|
| id 1 (superadmin), id 2 (operator) | Akun backoffice Master Data | dilewati |
| id 10–12, 14 | Pegawai unit `BOARDING`, dengan `roles` seperti Master Data: id 10 & 11 guru + musyrif, id 12 staf + pustakawan, id 14 staf + guru | disalin; id 10 & 11 jadi musyrif, id 14 guru (salah satu perannya guru), id 12 karyawan (seeder demo menaikkannya jadi pengelola) |
| id 13, 16 | Guru unit `SMA` (guru + kepala sekolah) dan `SMP` | dilewati dengan cakupan bawaan `MDM_UNIT_KARYAWAN=BOARDING`; disalin sebagai guru bila cakupan dikosongkan (seperti di `phpunit.xml`) |
| id 15 | Karyawan unit `SD` yang nonaktif | dilewati |
| id 100–131 | Siswa unit `BOARDING` | disalin; id 115 (lulus) & id 131 (mutasi) dilewati |
| id 140 | Siswa sudah dihapus di Master Data (`siswa` = null) | dilewati |
| id 150–151 | Siswa unit `SMA` | dilewati (di luar cakupan `MDM_UNIT_SISWA`) |
| id 160 | Orang tua | dilewati |

Semua akun masuk dengan kata sandi `MDM_FAKE_PASSWORD` (bawaan `password`), memakai email atau
username (NISN siswa, NIP/NUPTK pegawai).

## Memperbarui dari server Master Data

Supaya data dummy semua tim berasal dari satu sumber, ambil ulang dari Master Data dev/staging:

```bash
# .env: MDM_API_BASE_URL dan MDM_API_TOKEN mengarah ke Master Data dev
php artisan master:ekspor-fixture
```

`master:ekspor-fixture` tidak mengekspor `siswa.json` (data orang tua asli tidak boleh masuk repo).

Seeder demo mencari musyrif dan pengelola berdasarkan `users.id` Master Data (konstanta di
`database/seeders/Concerns/DataDemo.php`) dan butuh minimal 15 siswa aktif per jenis kelamin di unit
Boarding (13 ditempatkan + 2 belum punya kamar). Bila fixture diganti hasil ekspor, sesuaikan konstanta itu.
