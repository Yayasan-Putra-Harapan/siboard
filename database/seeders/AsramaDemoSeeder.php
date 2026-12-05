<?php

namespace Database\Seeders;

use App\Enums\JenisGedung;
use App\Enums\JenisIzin;
use App\Enums\Role;
use App\Enums\StatusIzin;
use App\Enums\StatusKesehatan;
use App\Enums\StatusKunjungan;
use App\Enums\StatusPembinaan;
use App\Enums\StatusSinkronisasi;
use App\Enums\TingkatPelanggaran;
use App\Models\CatatanKesehatan;
use App\Models\Gedung;
use App\Models\Izin;
use App\Models\Kamar;
use App\Models\KategoriPelanggaran;
use App\Models\Kunjungan;
use App\Models\Pelanggaran;
use App\Models\Pengumuman;
use App\Models\User;
use App\Services\MasterData\FakeMasterDataClient;
use App\Services\MasterData\Sinkronisasi;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use RuntimeException;

/**
 * Data demo asrama.
 *
 * Akun siswa/pegawai dan gedung TIDAK dibuat langsung. Seeder menjalankan sinkronisasi Master Data
 * dari fixture (database/fixtures/master-data), persis seperti data sungguhan masuk, lalu melengkapi
 * bagian milik SiBoard: peran musyrif/pengelola, poligon, kamar, penempatan, sesi presensi, dan aktivitas.
 * Satu-satunya akun lokal adalah admin@siboard.test.
 *
 * Poligon gedung adalah CONTOH di sekitar titik tengah config('asrama.peta'), bukan lahan Yayasan
 * Putra Harapan; gambar ulang lewat menu Gedung & Area. Area GDG-SMA berasal dari fixture Master Data
 * (contoh area yang dikelola Master Data, baca-saja di SiBoard).
 */
class AsramaDemoSeeder extends Seeder
{
    /** Akun fixture Master Data yang diberi peran khusus SiBoard. */
    /**
     * Kunci = users.id di fixture Master Data (email akun Master Data tidak disimpan di SiBoard).
     * Musyrif sudah datang dari fixture (roles guru + musyrif); pengelola diberikan di SiBoard.
     */
    private const PERAN_SIBOARD = [
        'pengelola' => [12, Role::Pengelola],      // Hasan Basri
        'musyrifPutra' => [10, Role::Musyrif],     // Ahmad Fauzi
        'musyrifPutri' => [11, Role::Musyrif],     // Siti Aminah
    ];

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('AsramaDemoSeeder berisi data demo dan tidak boleh dijalankan di produksi.');
        }

        fake()->seed(2026);

        $staf = $this->buatStaf();
        $gedung = $this->buatGedung($staf);
        $siswa = User::query()->where('role', Role::Siswa)->where('is_active', true)->orderBy('id')->get();
        $this->tempatkanSiswa($gedung, $siswa);
        $this->call(SesiPresensiDemoSeeder::class);
        $kategori = $this->buatKategoriPelanggaran();
        $this->buatAktivitas($staf, $siswa, $kategori);
        $this->call(PresensiDemoSeeder::class);
    }

    /** @return array<string, User> */
    private function buatStaf(): array
    {
        $admin = User::factory()->admin()->create([
            'name' => 'Admin Yayasan',
            'email' => 'admin@siboard.test',
            'no_hp' => '081200000001',
        ]);

        // Selalu dari fixture, apa pun MDM_DRIVER-nya: data demo tidak boleh bergantung pada server.
        $fixture = new FakeMasterDataClient(
            (string) config('master_data.fixtures'),
            (string) config('master_data.fake_password'),
        );
        $riwayat = app()->make(Sinkronisasi::class, ['client' => $fixture])
            ->jalankan(Sinkronisasi::BAGIAN, 'seeder', $admin);

        if ($riwayat->status !== StatusSinkronisasi::Sukses) {
            throw new RuntimeException("Sinkronisasi fixture Master Data gagal: {$riwayat->pesan}");
        }

        $hasil = ['admin' => $admin];
        foreach (self::PERAN_SIBOARD as $kunci => [$masterUserId, $role]) {
            $user = User::query()->where('master_user_id', $masterUserId)->firstOrFail();
            $user->update(['role' => $role]);
            $hasil[$kunci] = $user;
        }

        return $hasil;
    }

    /**
     * @param  array<string, User>  $staf
     * @return array<string, Gedung>
     */
    private function buatGedung(array $staf): array
    {
        $lat = (float) config('asrama.peta.lat');
        $lng = (float) config('asrama.peta.lng');
        $kotak = fn (float $dLat, float $dLng, float $tinggi, float $lebar) => [
            [$lat + $dLat, $lng + $dLng],
            [$lat + $dLat, $lng + $dLng + $lebar],
            [$lat + $dLat - $tinggi, $lng + $dLng + $lebar],
            [$lat + $dLat - $tinggi, $lng + $dLng],
        ];

        // Gedung dari Master Data (hasil sinkronisasi): SiBoard melengkapi peruntukan, dan area bila
        // bangunannya belum punya area di Master Data (seperti kedua asrama di fixture).
        $lengkapi = function (string $kode, array $data): Gedung {
            $g = Gedung::query()->where('kode', $kode)->firstOrFail();
            $g->update($data);

            return $g;
        };

        $gedung = [
            'putra' => $lengkapi('GDG-ASR-PA', [
                'jenis' => JenisGedung::Asrama, 'peruntukan' => 'L', 'poligon' => $kotak(0.0009, -0.0010, 0.0004, 0.0006),
            ]),
            'putri' => $lengkapi('GDG-ASR-PI', [
                'jenis' => JenisGedung::Asrama, 'peruntukan' => 'P', 'poligon' => $kotak(0.0009, 0.0004, 0.0004, 0.0006),
            ]),
            // Area GDG-SMA sudah dikirim Master Data (fixture bangunan.json): bentuk L (poligon cekung)
            // untuk memastikan ray casting tidak hanya diuji pada persegi. Areanya mengikuti Master Data
            // dan tidak diubah di sini; letaknya tetap di sekitar titik bawaan ASRAMA_PETA_LAT/LNG.
            'sekolah' => $lengkapi('GDG-SMA', []),
            // Gedung yang tidak tercatat sebagai bangunan di Master Data dibuat sebagai gedung lokal.
            'masjid' => Gedung::query()->create([
                'kode' => 'MSJ', 'nama' => 'Masjid Yayasan', 'jenis' => JenisGedung::Masjid,
                'poligon' => $kotak(0.0003, -0.0002, 0.0003, 0.0004),
            ]),
            'kantor' => Gedung::query()->create([
                'kode' => 'KTR', 'nama' => 'Kantor Yayasan', 'jenis' => JenisGedung::Kantor, 'poligon' => null,
                'keterangan' => 'Area belum diatur (contoh gedung tanpa poligon).',
            ]),
        ];

        $gedung['putra']->musyrif()->attach($staf['musyrifPutra']);
        $gedung['putri']->musyrif()->attach($staf['musyrifPutri']);

        foreach (['putra' => 'A', 'putri' => 'B'] as $kunci => $awalan) {
            foreach ([101, 102, 201, 202] as $nomor) {
                Kamar::query()->create([
                    'gedung_id' => $gedung[$kunci]->id,
                    'nama' => "{$awalan}-{$nomor}",
                    'lantai' => intdiv($nomor, 100),
                    'kapasitas' => $nomor === 202 ? 6 : 4,
                ]);
            }
        }

        return $gedung;
    }

    /**
     * @param  array<string, Gedung>  $gedung
     * @param  Collection<int, User>  $siswa
     */
    private function tempatkanSiswa(array $gedung, Collection $siswa): void
    {
        $masuk = now()->subMonths(4)->startOfMonth()->format('Y-m-d');

        foreach (['L' => 'putra', 'P' => 'putri'] as $jk => $kunci) {
            $kamar = $gedung[$kunci]->kamar()->orderBy('nama')->get();
            // 2 siswa per jenis kelamin sengaja belum ditempatkan (contoh untuk fitur penempatan).
            $antrian = $siswa->where('jenis_kelamin', $jk)->values()->slice(0, -2);

            foreach ($kamar as $k) {
                for ($i = 1; $i <= $k->kapasitas - 1 && $antrian->isNotEmpty(); $i++) {
                    /** @var User $s */
                    $s = $antrian->shift();
                    $k->penghuni()->create(['user_id' => $s->id, 'no_kasur' => (string) $i, 'tanggal_masuk' => $masuk]);
                }
            }
        }
    }

    /** @return Collection<int, KategoriPelanggaran> */
    private function buatKategoriPelanggaran(): Collection
    {
        $daftar = [
            ['Terlambat mengikuti apel/kegiatan', TingkatPelanggaran::Ringan, 5],
            ['Tidak mengikuti sholat berjamaah', TingkatPelanggaran::Ringan, 5],
            ['Kamar tidak rapi saat pemeriksaan', TingkatPelanggaran::Ringan, 3],
            ['Membawa/menggunakan HP di luar jam', TingkatPelanggaran::Sedang, 15],
            ['Terlambat kembali dari izin', TingkatPelanggaran::Sedang, 10],
            ['Keluar asrama tanpa izin', TingkatPelanggaran::Sedang, 20],
            ['Merokok', TingkatPelanggaran::Berat, 50],
            ['Berkelahi', TingkatPelanggaran::Berat, 75],
        ];

        return collect($daftar)->map(fn (array $k) => KategoriPelanggaran::query()->create([
            'nama' => $k[0], 'tingkat' => $k[1], 'poin' => $k[2],
        ]));
    }

    /**
     * @param  array<string, User>  $staf
     * @param  Collection<int, User>  $siswa
     * @param  Collection<int, KategoriPelanggaran>  $kategori
     */
    private function buatAktivitas(array $staf, Collection $siswa, Collection $kategori): void
    {
        $putra = $siswa->where('jenis_kelamin', 'L')->values();
        $putri = $siswa->where('jenis_kelamin', 'P')->values();
        $musyrifA = $staf['musyrifPutra'];
        $musyrifB = $staf['musyrifPutri'];

        // Izin: menunggu, sedang keluar & terlambat, sudah kembali, ditolak.
        Izin::query()->create([
            'siswa_id' => $putra[0]->id, 'jenis' => JenisIzin::Pulang, 'alasan' => 'Acara keluarga (pernikahan kakak).',
            'tujuan' => 'Rumah, Purbalingga', 'penjemput' => 'Ayah',
            'mulai' => now()->addDay()->setTime(14, 0), 'rencana_kembali' => now()->addDays(3)->setTime(17, 0),
            'status' => StatusIzin::Diajukan, 'diajukan_oleh' => $putra[0]->id,
        ]);
        Izin::query()->create([
            'siswa_id' => $putra[1]->id, 'jenis' => JenisIzin::Keluar, 'alasan' => 'Membeli perlengkapan sekolah.',
            'tujuan' => 'Toko buku dekat alun-alun',
            'mulai' => now()->subHours(5), 'rencana_kembali' => now()->subHours(2),
            'status' => StatusIzin::Keluar, 'diajukan_oleh' => $putra[1]->id,
            'diproses_oleh' => $musyrifA->id, 'diproses_at' => now()->subHours(6), 'keluar_at' => now()->subHours(5),
        ]);
        Izin::query()->create([
            'siswa_id' => $putri[0]->id, 'jenis' => JenisIzin::Keluar, 'alasan' => 'Kontrol ke dokter gigi.',
            'tujuan' => 'Klinik Pratama', 'mulai' => now()->subDays(3)->setTime(9, 0), 'rencana_kembali' => now()->subDays(3)->setTime(12, 0),
            'status' => StatusIzin::Kembali, 'diajukan_oleh' => $musyrifB->id, 'diproses_oleh' => $musyrifB->id,
            'diproses_at' => now()->subDays(3)->setTime(8, 0), 'keluar_at' => now()->subDays(3)->setTime(9, 5),
            'kembali_at' => now()->subDays(3)->setTime(11, 40),
        ]);
        Izin::query()->create([
            'siswa_id' => $putri[1]->id, 'jenis' => JenisIzin::Pulang, 'alasan' => 'Ingin pulang di tengah pekan.',
            'mulai' => now()->subDays(5)->setTime(13, 0), 'rencana_kembali' => now()->subDays(4)->setTime(17, 0),
            'status' => StatusIzin::Ditolak, 'diajukan_oleh' => $putri[1]->id, 'diproses_oleh' => $musyrifB->id,
            'diproses_at' => now()->subDays(6), 'catatan_petugas' => 'Bukan jadwal pulang; ajukan saat libur akhir pekan.',
        ]);

        // Pelanggaran + pembinaan.
        $catat = function (User $s, int $indeksKategori, int $hariLalu, User $oleh, StatusPembinaan $status, ?string $tindakan = null) use ($kategori) {
            $k = $kategori[$indeksKategori];
            $p = Pelanggaran::query()->create([
                'siswa_id' => $s->id, 'kategori_pelanggaran_id' => $k->id, 'tanggal' => now()->subDays($hariLalu)->format('Y-m-d'),
                'poin' => $k->poin, 'status_pembinaan' => $status, 'dicatat_oleh' => $oleh->id,
            ]);
            if ($tindakan !== null) {
                $p->pembinaan()->create(['tanggal' => now()->subDays(max(0, $hariLalu - 1))->format('Y-m-d'), 'tindakan' => $tindakan, 'ditangani_oleh' => $oleh->id]);
            }
        };
        $catat($putra[2], 0, 2, $musyrifA, StatusPembinaan::Belum);
        $catat($putra[2], 3, 9, $musyrifA, StatusPembinaan::Selesai, 'Teguran lisan, HP dititipkan ke musyrif selama 1 pekan.');
        $catat($putra[3], 5, 12, $musyrifA, StatusPembinaan::Proses, 'Pemanggilan orang tua dijadwalkan.');
        $catat($putri[2], 2, 1, $musyrifB, StatusPembinaan::Belum);
        $catat($putri[3], 1, 4, $musyrifB, StatusPembinaan::Selesai, 'Nasihat dan hafalan tambahan.');

        // Kunjungan.
        Kunjungan::query()->create([
            'siswa_id' => $putra[4]->id, 'nama_pengunjung' => 'Bapak Slamet', 'hubungan' => 'Ayah', 'no_hp' => '081234567890',
            'jumlah_orang' => 2, 'jadwal' => now()->setTime(15, 30), 'status' => StatusKunjungan::Dijadwalkan, 'dicatat_oleh' => $musyrifA->id,
        ]);
        Kunjungan::query()->create([
            'siswa_id' => $putri[4]->id, 'nama_pengunjung' => 'Ibu Wartini', 'hubungan' => 'Ibu',
            'jumlah_orang' => 1, 'jadwal' => now()->addDays(2)->setTime(10, 0), 'status' => StatusKunjungan::Dijadwalkan, 'dicatat_oleh' => $musyrifB->id,
        ]);

        // Kesehatan.
        CatatanKesehatan::query()->create([
            'siswa_id' => $putri[5]->id, 'tanggal' => now()->subHours(20), 'keluhan' => 'Demam dan pusing sejak malam.',
            'suhu' => 38.2, 'tindakan' => 'Paracetamol, istirahat di kamar.', 'status' => StatusKesehatan::Istirahat, 'dicatat_oleh' => $musyrifB->id,
        ]);
        CatatanKesehatan::query()->create([
            'siswa_id' => $putra[5]->id, 'tanggal' => now()->subDays(6), 'keluhan' => 'Sakit perut.',
            'tindakan' => 'Obat maag.', 'status' => StatusKesehatan::Sembuh, 'dicatat_oleh' => $musyrifA->id,
        ]);

        // Pengumuman.
        Pengumuman::query()->create([
            'judul' => 'Jadwal kunjungan orang tua', 'disematkan' => true, 'terbit_at' => now()->subDay(), 'penulis_id' => $staf['pengelola']->id,
            'isi' => "Kunjungan orang tua dibuka setiap Sabtu dan Ahad pukul 09.00–16.00.\nHarap mendaftar ke musyrif paling lambat H-1.",
            'target_role' => [],
        ]);
        Pengumuman::query()->create([
            'judul' => 'Pemeriksaan kebersihan kamar', 'disematkan' => false, 'terbit_at' => now()->subHours(3), 'penulis_id' => $staf['pengelola']->id,
            'isi' => 'Pemeriksaan kebersihan kamar dilaksanakan Jumat pagi setelah kegiatan subuh.',
            'target_role' => [Role::Siswa->value, Role::Musyrif->value],
        ]);
    }
}
