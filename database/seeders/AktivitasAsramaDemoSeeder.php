<?php

namespace Database\Seeders;

use App\Enums\JenisIzin;
use App\Enums\Role;
use App\Enums\StatusKesehatan;
use App\Enums\StatusPembinaan;
use App\Enums\TingkatPelanggaran;
use App\Models\CatatanKesehatan;
use App\Models\HariLibur;
use App\Models\Izin;
use App\Models\KategoriPelanggaran;
use App\Models\Kunjungan;
use App\Models\Pelanggaran;
use App\Models\Pengumuman;
use App\Models\User;
use App\Services\Asrama\LayananIzin;
use App\Services\Asrama\LayananKesehatan;
use App\Services\Asrama\LayananKunjungan;
use App\Services\Asrama\LayananPelanggaran;
use App\Services\Asrama\LayananPengumuman;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Seeders\Concerns\DataDemo;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Aktivitas asrama contoh, dibuat lewat Service aplikasi pada jam kejadiannya (lihat DataDemo::pada):
 *
 * | Modul      | Isi                                                                                  |
 * |------------|--------------------------------------------------------------------------------------|
 * | Izin       | semua status (diajukan, disetujui, keluar & terlambat kembali, kembali, ditolak,     |
 * |            | dibatalkan) dan semua jenis; foto bukti wajib terlampir                              |
 * | Dispensasi | lomba MTQ (sudah selesai) dan study tour (mendatang, satu siswa dibatalkan)           |
 * | Kesehatan  | sakit dengan izin sakit yang masih berjalan, yang sudah sembuh, dan tanpa izin       |
 * | Pelanggaran| ringan s.d. berat, status pembinaan belum / proses / selesai                          |
 * | Kunjungan  | hari ini (dijadwalkan → berlangsung → selesai mengikuti jam seed), mendatang, selesai,|
 * |            | batal                                                                                |
 * | Pengumuman | disematkan, per peran, dan satu draf                                                 |
 *
 * Siswa dipilih dari penghuni asrama urut ID Master Data. Setiap siswa paling banyak punya satu izin
 * yang belum selesai, sama seperti aturan aplikasi.
 */
class AktivitasAsramaDemoSeeder extends Seeder
{
    use DataDemo;

    private const PENGHUNI_MINIMAL = 13;

    private CarbonImmutable $sekarang;

    public function __construct(
        private readonly LayananIzin $izin,
        private readonly LayananKesehatan $kesehatan,
        private readonly LayananPelanggaran $pelanggaran,
        private readonly LayananKunjungan $kunjungan,
        private readonly LayananPengumuman $pengumuman,
    ) {}

    public function run(): void
    {
        $this->pastikanBukanProduksi();
        $this->sekarang = now();

        $pengelola = $this->akun(self::PENGELOLA);
        $musyrifPutra = $this->akun(self::MUSYRIF_PUTRA);
        $musyrifPutri = $this->akun(self::MUSYRIF_PUTRI);
        $putra = $this->penghuni(self::ASRAMA_PUTRA);
        $putri = $this->penghuni(self::ASRAMA_PUTRI);

        if ($putra->count() < self::PENGHUNI_MINIMAL || $putri->count() < self::PENGHUNI_MINIMAL) {
            throw new RuntimeException('Butuh minimal '.self::PENGHUNI_MINIMAL.' penghuni per asrama. Jalankan GedungKamarDemoSeeder dulu.');
        }

        $this->izinSiswa($musyrifPutra, $musyrifPutri, $putra, $putri);
        $this->dispensasi($pengelola, $putra, $putri);
        $this->catatanKesehatan($musyrifPutra, $musyrifPutri, $putra, $putri);
        $this->pelanggaranDanPembinaan($musyrifPutra, $musyrifPutri, $putra, $putri);
        $this->kunjunganOrangTua($musyrifPutra, $musyrifPutri, $putra, $putri);
        $this->papanPengumuman($pengelola);

        $this->command?->line(sprintf(
            '  Aktivitas: %d izin, %d catatan kesehatan, %d pelanggaran, %d kunjungan, %d pengumuman.',
            Izin::query()->count(), CatatanKesehatan::query()->count(), Pelanggaran::query()->count(),
            Kunjungan::query()->count(), Pengumuman::query()->count(),
        ));
    }

    /**
     * @param  Collection<int, User>  $putra
     * @param  Collection<int, User>  $putri
     */
    private function izinSiswa(User $musyrifPutra, User $musyrifPutri, Collection $putra, Collection $putri): void
    {
        // Diajukan siswa, menunggu persetujuan: pulang besok.
        $this->pada($this->jamLalu(2), fn () => $this->izin->ajukan($putra[0], [
            'jenis' => JenisIzin::Pulang->value,
            'alasan' => 'Acara keluarga (pernikahan kakak).',
            'tujuan' => 'Rumah, Purbalingga',
            'penjemput' => 'Ayah',
            'mulai' => $this->waktu($this->sekarang->addDay()->setTime(14, 0)),
            'rencana_kembali' => $this->waktu($this->sekarang->addDays(3)->setTime(17, 0)),
            'bukti' => $this->fotoBukti('Undangan pernikahan', "Siswa: {$putra[0]->name}", 'Akad nikah kakak kandung di Purbalingga.'),
        ]));

        // Disetujui & sedang keluar, sudah lewat rencana kembali (muncul di tab "terlambat").
        $keluar = $this->pada($this->jamLalu(7), fn () => $this->izin->ajukan($putra[1], [
            'jenis' => JenisIzin::Keluar->value,
            'alasan' => 'Membeli perlengkapan sekolah.',
            'tujuan' => 'Toko buku dekat alun-alun',
            'mulai' => $this->waktu($this->jamLalu(5)),
            'rencana_kembali' => $this->waktu($this->jamLalu(2)),
            'bukti' => $this->fotoBukti('Surat izin orang tua', "Siswa: {$putra[1]->name}", 'Keperluan: membeli buku dan alat tulis.'),
        ])->data);
        $this->pada($this->jamLalu(6), fn () => $this->izin->proses($musyrifPutra, $keluar, 'setujui'));
        $this->pada($this->jamLalu(5), fn () => $this->izin->proses($musyrifPutra, $keluar, 'keluar'));

        // Dibatalkan siswa sendiri sebelum diproses.
        $batal = $this->pada($this->hariLalu(4, '10:00'), fn () => $this->izin->ajukan($putra[6], [
            'jenis' => JenisIzin::Keluar->value,
            'alasan' => 'Potong rambut.',
            'tujuan' => 'Pangkas rambut depan yayasan',
            'mulai' => $this->waktu($this->hariLalu(4, '13:00')),
            'rencana_kembali' => $this->waktu($this->hariLalu(4, '14:00')),
            'bukti' => $this->fotoBukti('Surat izin orang tua', "Siswa: {$putra[6]->name}", 'Keperluan: potong rambut.'),
        ])->data);
        $this->pada($this->hariLalu(4, '11:00'), fn () => $this->izin->proses($putra[6], $batal, 'batalkan'));

        // Dicatat musyrif (langsung disetujui), keluar, lalu kembali tepat waktu.
        $kontrol = $this->pada($this->hariLalu(3, '08:00'), fn () => $this->izin->ajukan($musyrifPutri, [
            'siswa_id' => $putri[0]->id,
            'jenis' => JenisIzin::Keluar->value,
            'alasan' => 'Kontrol ke dokter gigi.',
            'tujuan' => 'Klinik Pratama',
            'mulai' => $this->waktu($this->hariLalu(3, '09:00')),
            'rencana_kembali' => $this->waktu($this->hariLalu(3, '12:00')),
            'bukti' => $this->fotoBukti('Kartu kontrol klinik gigi', "Pasien: {$putri[0]->name}", 'Jadwal kontrol pukul 09.30.'),
        ])->data);
        $this->pada($this->hariLalu(3, '09:05'), fn () => $this->izin->proses($musyrifPutri, $kontrol, 'keluar'));
        $this->pada($this->hariLalu(3, '11:40'), fn () => $this->izin->proses($musyrifPutri, $kontrol, 'kembali'));

        // Ditolak musyrif dengan alasan.
        $ditolak = $this->pada($this->hariLalu(6, '19:00'), fn () => $this->izin->ajukan($putri[1], [
            'jenis' => JenisIzin::Pulang->value,
            'alasan' => 'Ingin pulang di tengah pekan.',
            'tujuan' => 'Rumah, Banyumas',
            'penjemput' => 'Ibu',
            'mulai' => $this->waktu($this->hariLalu(5, '13:00')),
            'rencana_kembali' => $this->waktu($this->hariLalu(4, '17:00')),
            'bukti' => $this->fotoBukti('Surat permohonan orang tua', "Siswa: {$putri[1]->name}"),
        ])->data);
        $this->pada($this->hariLalu(6, '20:15'), fn () => $this->izin->proses(
            $musyrifPutri, $ditolak, 'tolak', 'Bukan jadwal pulang; ajukan saat libur akhir pekan.',
        ));

        // Disetujui, berangkat besok pagi (tab "aktif", belum keluar).
        $besok = $this->pada($this->jamLalu(3), fn () => $this->izin->ajukan($putri[6], [
            'jenis' => JenisIzin::Keluar->value,
            'alasan' => 'Kontrol mata dan mengambil kacamata baru.',
            'tujuan' => 'Optik dekat alun-alun',
            'mulai' => $this->waktu($this->sekarang->addDay()->setTime(8, 0)),
            'rencana_kembali' => $this->waktu($this->sekarang->addDay()->setTime(11, 0)),
            'bukti' => $this->fotoBukti('Jadwal kontrol optik', "Siswa: {$putri[6]->name}"),
        ])->data);
        $this->pada($this->jamLalu(1), fn () => $this->izin->proses($musyrifPutri, $besok, 'setujui'));
    }

    /**
     * Dispensasi massal oleh pengelola: satu surat tugas, satu kode kelompok.
     *
     * @param  Collection<int, User>  $putra
     * @param  Collection<int, User>  $putri
     */
    private function dispensasi(User $pengelola, Collection $putra, Collection $putri): void
    {
        $mtq = $this->pada($this->hariLalu(11, '10:00'), fn () => $this->izin->dispensasi($pengelola, [
            'siswa_ids' => [$putra[8]->id, $putra[9]->id, $putri[8]->id],
            'alasan' => 'Lomba MTQ tingkat kabupaten',
            'tujuan' => 'Pendopo Kabupaten Banyumas',
            'mulai' => $this->waktu($this->hariLalu(9, '06:00')),
            'rencana_kembali' => $this->waktu($this->hariLalu(9, '17:00')),
            'bukti' => $this->fotoBukti('Surat tugas lomba MTQ', 'Peserta: 3 siswa asrama', 'Pendamping: pengelola asrama'),
        ])->data);
        foreach ($mtq as $izin) {
            $this->pada($this->hariLalu(9, '17:30'), fn () => $this->izin->proses($pengelola, $izin, 'kembali'));
        }

        $berangkat = $this->sekarang->addDays(5)->setTime(7, 0);
        $studyTour = $this->pada($this->hariLalu(1, '09:00'), fn () => $this->izin->dispensasi($pengelola, [
            'siswa_ids' => [$putra[10]->id, $putra[11]->id, $putri[10]->id, $putri[11]->id],
            'alasan' => 'Study tour kelas X',
            'tujuan' => 'Museum Benteng Vredeburg, Yogyakarta',
            'mulai' => $this->waktu($berangkat),
            'rencana_kembali' => $this->waktu($berangkat->setTime(17, 0)),
            'bukti' => $this->fotoBukti('Surat edaran study tour', 'Berangkat: '.$berangkat->format('d-m-Y').' pukul 07.00'),
        ])->data);

        // Siswa batal ikut kegiatan: dispensasinya dibatalkan, sesi hari itu kembali wajib.
        $batal = collect($studyTour)->firstWhere('siswa_id', $putri[11]->id);
        if ($batal instanceof Izin) {
            $this->pada($this->hariLalu(1, '14:00'), fn () => $this->izin->proses(
                $pengelola, $batal, 'batalkan', 'Batal ikut: orang tua tidak mengizinkan.',
            ));
        }
    }

    /**
     * @param  Collection<int, User>  $putra
     * @param  Collection<int, User>  $putri
     */
    private function catatanKesehatan(User $musyrifPutra, User $musyrifPutri, Collection $putra, Collection $putri): void
    {
        // Sedang sakit: izin sakit dari catatan kesehatan berlaku sampai besok pagi.
        $demam = $this->jamLalu(20);
        $this->pada($demam->addMinutes(15), fn () => $this->kesehatan->catat($musyrifPutri, [
            'siswa_id' => $putri[5]->id,
            'tanggal' => $this->waktu($demam),
            'keluhan' => 'Demam dan pusing sejak malam.',
            'suhu' => 38.2,
            'tindakan' => 'Paracetamol, istirahat di kamar.',
            'status' => StatusKesehatan::Istirahat->value,
            'izin_sakit_sampai' => $this->waktu($this->sekarang->addDay()->setTime(7, 0)),
        ]));

        // Pernah sakit dengan izin sakit, lalu sembuh: izinnya selesai saat catatan diubah ke sembuh.
        $data = [
            'siswa_id' => $putra[7]->id,
            'tanggal' => $this->waktu($this->hariLalu(10, '20:30')),
            'keluhan' => 'Demam tinggi dan batuk.',
            'suhu' => 38.9,
            'tindakan' => 'Obat penurun panas, dipantau musyrif.',
        ];
        $flu = $this->pada($this->hariLalu(10, '21:00'), fn () => $this->kesehatan->catat($musyrifPutra, [
            ...$data,
            'status' => StatusKesehatan::Istirahat->value,
            'izin_sakit_sampai' => $this->waktu($this->hariLalu(8, '07:00')),
        ])->data);
        $this->pada($this->hariLalu(8, '06:30'), fn () => $this->kesehatan->perbarui($musyrifPutra, $flu, [
            ...$data,
            'tindakan' => 'Obat penurun panas. Sudah tidak demam, kembali ikut kegiatan.',
            'status' => StatusKesehatan::Sembuh->value,
        ]));

        // Keluhan ringan, langsung sembuh tanpa izin sakit.
        $this->pada($this->hariLalu(6, '20:00'), fn () => $this->kesehatan->catat($musyrifPutra, [
            'siswa_id' => $putra[5]->id,
            'tanggal' => $this->waktu($this->hariLalu(6, '19:45')),
            'keluhan' => 'Sakit perut setelah makan malam.',
            'suhu' => null,
            'tindakan' => 'Obat maag dan air hangat.',
            'status' => StatusKesehatan::Sembuh->value,
        ]));
    }

    /**
     * @param  Collection<int, User>  $putra
     * @param  Collection<int, User>  $putri
     */
    private function pelanggaranDanPembinaan(User $musyrifPutra, User $musyrifPutri, Collection $putra, Collection $putri): void
    {
        $kategori = $this->kategoriPelanggaran();

        $catat = fn (User $petugas, User $siswa, string $jenis, int $hariLalu, string $jam, ?string $deskripsi = null): Pelanggaran => $this->pada(
            $this->hariLalu($hariLalu, $jam),
            fn () => $this->pelanggaran->catat($petugas, [
                'siswa_id' => $siswa->id,
                'kategori_pelanggaran_id' => $kategori[$jenis]->id,
                'tanggal' => $this->hariLalu($hariLalu, $jam)->format('Y-m-d'),
                'deskripsi' => $deskripsi,
            ])->data,
        );
        $bina = fn (User $petugas, Pelanggaran $p, int $hariLalu, string $tindakan, StatusPembinaan $status) => $this->pada(
            $this->hariLalu($hariLalu, '16:00'),
            fn () => $this->pelanggaran->bina($petugas, $p, [
                'tanggal' => $this->hariLalu($hariLalu, '16:00')->format('Y-m-d'),
                'tindakan' => $tindakan,
                'catatan' => null,
                'status_pembinaan' => $status->value,
            ]),
        );

        $catat($musyrifPutra, $putra[2], 'terlambat_apel', 2, '21:15');
        $hp = $catat($musyrifPutra, $putra[2], 'hp', 9, '22:00', 'Bermain gim di kamar setelah apel malam.');
        $bina($musyrifPutra, $hp, 8, 'Teguran lisan, HP dititipkan ke musyrif selama 1 pekan.', StatusPembinaan::Selesai);

        $kabur = $catat($musyrifPutra, $putra[3], 'tanpa_izin', 12, '16:00', 'Keluar ke warung internet tanpa izin.');
        $bina($musyrifPutra, $kabur, 11, 'Pemanggilan orang tua dijadwalkan.', StatusPembinaan::Proses);

        $kelahi = $catat($musyrifPutra, $putra[12], 'berkelahi', 20, '13:00', 'Berkelahi dengan teman sekamar karena saling ejek.');
        $bina($musyrifPutra, $kelahi, 19, 'Mediasi kedua pihak dan pemanggilan orang tua.', StatusPembinaan::Proses);
        $bina($musyrifPutra, $kelahi, 15, 'Orang tua hadir; siswa menandatangani surat pernyataan.', StatusPembinaan::Selesai);

        $catat($musyrifPutri, $putri[2], 'kamar', 1, '06:30');
        $sholat = $catat($musyrifPutri, $putri[3], 'sholat', 4, '05:10');
        $bina($musyrifPutri, $sholat, 3, 'Nasihat dan hafalan tambahan.', StatusPembinaan::Selesai);
    }

    /** @return array<string, KategoriPelanggaran> */
    private function kategoriPelanggaran(): array
    {
        $daftar = [
            'terlambat_apel' => ['Terlambat mengikuti apel/kegiatan', TingkatPelanggaran::Ringan, 5],
            'sholat' => ['Tidak mengikuti sholat berjamaah', TingkatPelanggaran::Ringan, 5],
            'kamar' => ['Kamar tidak rapi saat pemeriksaan', TingkatPelanggaran::Ringan, 3],
            'hp' => ['Membawa/menggunakan HP di luar jam', TingkatPelanggaran::Sedang, 15],
            'terlambat_izin' => ['Terlambat kembali dari izin', TingkatPelanggaran::Sedang, 10],
            'tanpa_izin' => ['Keluar asrama tanpa izin', TingkatPelanggaran::Sedang, 20],
            'merokok' => ['Merokok', TingkatPelanggaran::Berat, 50],
            'berkelahi' => ['Berkelahi', TingkatPelanggaran::Berat, 75],
        ];

        $hasil = [];
        foreach ($daftar as $kunci => [$nama, $tingkat, $poin]) {
            $hasil[$kunci] = $this->pelanggaran->simpanKategori([
                'nama' => $nama, 'tingkat' => $tingkat->value, 'poin' => $poin, 'keterangan' => null, 'is_active' => true,
            ])->data;
        }

        return $hasil;
    }

    /**
     * @param  Collection<int, User>  $putra
     * @param  Collection<int, User>  $putri
     */
    private function kunjunganOrangTua(User $musyrifPutra, User $musyrifPutri, Collection $putra, Collection $putri): void
    {
        $jadwalkan = fn (User $petugas, CarbonImmutable $dicatat, array $data) => $this->pada(
            $dicatat,
            fn () => $this->kunjungan->jadwalkan($petugas, [...$data, 'catatan' => $data['catatan'] ?? null])->data,
        );

        // Hari ini pukul 15.30: dijadwalkan, berlangsung, atau selesai tergantung jam seed.
        $sore = $this->sekarang->setTime(15, 30);
        $hariIni = $jadwalkan($musyrifPutra, $this->hariLalu(2, '19:00'), [
            'siswa_id' => $putra[4]->id, 'nama_pengunjung' => 'Bapak Slamet', 'hubungan' => 'Ayah',
            'no_hp' => '081234567890', 'jumlah_orang' => 2, 'jadwal' => $this->waktu($sore),
            'catatan' => 'Membawa perlengkapan kamar.',
        ]);
        $this->bilaSudah($this->sekarang, $sore->addMinutes(5), fn () => $this->kunjungan->proses($musyrifPutra, $hariIni, 'check-in'));
        $this->bilaSudah($this->sekarang, $sore->setTime(17, 0), fn () => $this->kunjungan->proses($musyrifPutra, $hariIni, 'check-out'));

        // Mendatang.
        $jadwalkan($musyrifPutri, $this->hariLalu(1, '16:00'), [
            'siswa_id' => $putri[4]->id, 'nama_pengunjung' => 'Ibu Wartini', 'hubungan' => 'Ibu',
            'no_hp' => null, 'jumlah_orang' => 1, 'jadwal' => $this->waktu($this->sekarang->addDays(2)->setTime(10, 0)),
        ]);

        // Ahad lalu, selesai.
        $ahad = $this->sekarang->previous(CarbonInterface::SUNDAY);
        $selesai = $jadwalkan($musyrifPutri, $ahad->subDays(3)->setTime(19, 30), [
            'siswa_id' => $putri[7]->id, 'nama_pengunjung' => 'Bapak Darsono', 'hubungan' => 'Ayah',
            'no_hp' => '085712345678', 'jumlah_orang' => 3, 'jadwal' => $this->waktu($ahad->setTime(10, 0)),
        ]);
        $this->pada($ahad->setTime(10, 5), fn () => $this->kunjungan->proses($musyrifPutri, $selesai, 'check-in'));
        $this->pada($ahad->setTime(12, 30), fn () => $this->kunjungan->proses($musyrifPutri, $selesai, 'check-out'));

        // Dibatalkan sebelum hari H.
        $batal = $jadwalkan($musyrifPutra, $this->hariLalu(5, '09:00'), [
            'siswa_id' => $putra[3]->id, 'nama_pengunjung' => 'Bapak Wahyudi', 'hubungan' => 'Wali',
            'no_hp' => '081398765432', 'jumlah_orang' => 1, 'jadwal' => $this->waktu($this->hariLalu(3, '10:00')),
        ]);
        $this->pada($this->hariLalu(4, '08:00'), fn () => $this->kunjungan->proses($musyrifPutra, $batal, 'batal'));
    }

    private function papanPengumuman(User $pengelola): void
    {
        $umumkan = fn (CarbonImmutable $waktu, array $data) => $this->pada(
            $waktu,
            fn () => $this->pengumuman->simpan($pengelola, [...$data, 'disematkan' => $data['disematkan'] ?? false, 'terbitkan' => $data['terbitkan'] ?? true]),
        );

        $umumkan($this->hariLalu(7, '08:00'), [
            'judul' => 'Jadwal kunjungan orang tua',
            'isi' => "Kunjungan orang tua dibuka setiap Sabtu dan Ahad pukul 09.00–16.00.\nHarap mendaftar ke musyrif paling lambat H-1.",
            'target_role' => [],
            'disematkan' => true,
        ]);

        $libur = HariLibur::query()->where('keterangan', 'Libur akhir semester')->first();
        if ($libur !== null) {
            $umumkan($this->hariLalu(2, '10:00'), [
                'judul' => 'Libur akhir semester',
                'isi' => "Libur akhir semester {$libur->mulai->translatedFormat('j F')} – {$libur->selesai->translatedFormat('j F Y')}. "
                    .'Siswa dijemput orang tua; presensi asrama tidak berlaku selama libur.',
                'target_role' => [Role::Siswa->value, Role::Musyrif->value],
            ]);
        }

        $umumkan($this->hariLalu(1, '13:00'), [
            'judul' => 'Rapat koordinasi pembina asrama',
            'isi' => 'Rapat evaluasi pembinaan semester ini, Kamis pukul 13.00 di Kantor Yayasan.',
            'target_role' => [Role::Pengelola->value, Role::Musyrif->value, Role::Guru->value],
        ]);

        $umumkan($this->jamLalu(3), [
            'judul' => 'Pemeriksaan kebersihan kamar',
            'isi' => 'Pemeriksaan kebersihan kamar dilaksanakan Jumat pagi setelah kegiatan subuh.',
            'target_role' => [Role::Siswa->value, Role::Musyrif->value],
        ]);

        $umumkan($this->hariLalu(1, '20:00'), [
            'judul' => 'Rencana pesantren kilat Ramadhan',
            'isi' => 'Draf susunan kegiatan pesantren kilat. Belum diterbitkan.',
            'target_role' => [Role::Siswa->value],
            'terbitkan' => false,
        ]);
    }

    private function hariLalu(int $hari, string $jam): CarbonImmutable
    {
        return $this->sekarang->subDays($hari)->setTimeFromTimeString($jam);
    }

    private function jamLalu(int $jam): CarbonImmutable
    {
        return $this->sekarang->subHours($jam);
    }

    /** Bentuk tanggal & jam seperti hasil FormRequest. */
    private function waktu(CarbonInterface $waktu): string
    {
        return $waktu->format('Y-m-d H:i:s');
    }
}
