<?php

namespace App\Services\Presensi;

use App\Enums\Kehadiran;
use App\Models\User;
use App\Services\LayananOpsi;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Rekap kehadiran per orang untuk satu periode (PLAN 4.5), memakai StatusKehadiran yang sama dengan
 * halaman presensi & pantau. Musyrif: siswa binaan; admin & pengelola: semua siswa asrama.
 */
final class RekapKehadiran
{
    public const URUT = ['persen', 'nama', 'alpa'];

    public function __construct(
        private readonly StatusKehadiran $status,
        private readonly LayananOpsi $opsi,
    ) {}

    /**
     * Rekap siswa asrama (presensi guru & karyawan ada di aplikasi Presensi Pegawai).
     *
     * @param  array<string, mixed>  $filter  dari, sampai (Y-m-d), gedung_id, q, urut
     * @return array{filter: array<string, string>, baris: list<array<string, mixed>>, tanggal: list<array<string, mixed>>, sesi: object, ringkasan: array<string, mixed>, opsi: array<string, mixed>}
     */
    public function data(User $petugas, array $filter): array
    {
        $sekarang = CarbonImmutable::instance(now());
        [$dari, $sampai] = $this->periode($filter, $sekarang);

        $gedungId = $this->teks($filter, 'gedung_id');
        $gedung = ctype_digit($gedungId) ? (int) $gedungId : null;
        $q = trim($this->teks($filter, 'q'));
        $urut = in_array($filter['urut'] ?? null, self::URUT, true) ? $this->teks($filter, 'urut') : 'persen';

        $orang = $petugas->siswaTerlihat()
            ->where('is_active', true)
            ->with('penempatanAktif.kamar.gedung')
            ->when($gedung !== null, fn (Builder $b) => $b->whereHas('penempatanAktif.kamar', fn (Builder $k) => $k->where('gedung_id', $gedung)))
            ->when($q !== '', fn (Builder $b) => $b->where(fn (Builder $w) => $w->where('name', 'like', "%{$q}%")->orWhere('nomor_induk', 'like', "%{$q}%")))
            ->orderBy('name')
            ->limit(1000)
            ->get();

        $catatan = $this->status->rentangBanyak($orang, $dari, $sampai, $sekarang);
        $baris = [];
        $semua = [];
        /** @var array<int, string> $namaSesi */
        $namaSesi = [];

        foreach ($orang as $u) {
            $c = $catatan[$u->id] ?? [];
            if ($c === []) {
                continue; // tidak punya sesi wajib di periode ini (mis. belum menghuni kamar)
            }
            array_push($semua, ...$c);
            $r = StatusKehadiran::ringkas($c);
            $kamar = $u->penempatanAktif?->kamar;

            $alpa = [];
            $manual = 0;
            $harian = [];
            foreach ($c as $x) {
                $namaSesi[$x->sesi->id] = $x->sesi->nama;
                // Matriks harian: status tiap sesi per tanggal (m = koreksi manual).
                $harian[$x->tanggal][] = ['s' => $x->sesi->id, 'k' => $x->status->value, 'm' => $x->koreksi !== null];
                $manual += $x->koreksi === null ? 0 : 1;
                if ($x->status === Kehadiran::Alpa) {
                    $alpa[] = CarbonImmutable::parse($x->tanggal)->translatedFormat('D j M').' · '.$x->sesi->nama;
                }
            }

            $baris[] = [
                'id' => $u->id,
                'name' => $u->name,
                'nomor_induk' => $u->nomor_induk,
                'kamar' => $kamar === null ? null : "{$kamar->gedung->nama} · {$kamar->nama}",
                'jumlah' => $r['jumlah'],
                'wajib' => $r['wajib'],
                'hadir' => $r['hadir'],
                'persen' => $r['persen'],
                'manual' => $manual,
                'alpa' => $alpa,
                'harian' => $harian,
            ];
        }

        usort($baris, match ($urut) {
            'nama' => fn (array $a, array $b) => strcmp($a['name'], $b['name']),
            'alpa' => fn (array $a, array $b) => [-count($a['alpa']), $a['name']] <=> [-count($b['alpa']), $b['name']],
            default => fn (array $a, array $b) => [$a['persen'] ?? 101, $a['name']] <=> [$b['persen'] ?? 101, $b['name']],
        });

        return [
            'filter' => [
                'dari' => $dari->format('Y-m-d'),
                'sampai' => $sampai->format('Y-m-d'),
                'gedung_id' => $gedung === null ? '' : (string) $gedung,
                'q' => $q,
                'urut' => $urut,
                'label' => $dari->translatedFormat('j M Y').' – '.$sampai->translatedFormat('j M Y'),
            ],
            'baris' => $baris,
            'tanggal' => $this->kolomTanggal($dari, $sampai),
            'sesi' => (object) $namaSesi,
            'ringkasan' => [...StatusKehadiran::ringkas($semua), 'orang' => count($baris)],
            'opsi' => [
                'gedung' => $this->opsi->gedungAsrama($petugas),
            ],
        ];
    }

    /**
     * Baris CSV (pemisah titik koma untuk Excel berbahasa Indonesia).
     *
     * @param  array{filter: array<string, string>, baris: list<array<string, mixed>>}  $data  hasil data()
     * @return iterable<list<mixed>>
     */
    public static function barisCsv(array $data): iterable
    {
        yield ['Periode', $data['filter']['label']];
        yield ['Nama', 'Nomor induk', 'Kamar', 'Sesi wajib', 'Tepat waktu', 'Terlambat', 'Hadir (tanpa batas)', 'Izin',
            'Sakit', 'Alpa', 'Belum', 'Koreksi manual', 'Persen hadir', 'Daftar alpa'];

        foreach ($data['baris'] as $b) {
            /** @var array<string, int> $j */
            $j = $b['jumlah'];
            /** @var list<string> $alpa */
            $alpa = $b['alpa'];

            yield [$b['name'], $b['nomor_induk'], $b['kamar'], $b['wajib'], $j['tepat_waktu'], $j['terlambat'], $j['hadir'],
                $j['izin'], $j['sakit'], $j['alpa'], $j['belum'], $b['manual'],
                $b['persen'] === null ? '' : str_replace('.', ',', (string) $b['persen']), implode('; ', $alpa)];
        }
    }

    /**
     * Kepala kolom matriks harian.
     *
     * @return list<array{tanggal: string, tgl: string, hari: string, akhir_pekan: bool}>
     */
    private function kolomTanggal(CarbonImmutable $dari, CarbonImmutable $sampai): array
    {
        $kolom = [];
        for ($d = $dari; $d->lessThanOrEqualTo($sampai); $d = $d->addDay()) {
            $kolom[] = [
                'tanggal' => $d->format('Y-m-d'),
                'tgl' => $d->format('j'),
                'hari' => $d->translatedFormat('D'),
                'akhir_pekan' => $d->isWeekend(),
            ];
        }

        return $kolom;
    }

    /** @param  array<string, mixed>  $filter */
    private function teks(array $filter, string $kunci): string
    {
        $nilai = $filter[$kunci] ?? '';

        return is_scalar($nilai) ? (string) $nilai : '';
    }

    /**
     * @param  array<string, mixed>  $filter
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function periode(array $filter, CarbonImmutable $sekarang): array
    {
        $baca = function (string $nilai) use ($sekarang): ?CarbonImmutable {
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $nilai) !== 1) {
                return null;
            }
            $t = CarbonImmutable::createFromFormat('!Y-m-d', $nilai, $sekarang->getTimezone());

            return $t instanceof CarbonImmutable ? $t : null;
        };

        $hariIni = $sekarang->startOfDay();
        $sampai = $baca($this->teks($filter, 'sampai')) ?? $hariIni;
        $sampai = $sampai->greaterThan($hariIni) ? $hariIni : $sampai;
        $dari = $baca($this->teks($filter, 'dari')) ?? $sampai->startOfMonth();
        if ($dari->greaterThan($sampai)) {
            [$dari, $sampai] = [$sampai, $dari];
        }

        $maks = max(1, (int) config('presensi.rekap_maks_hari', 31));
        if ($dari->diffInDays($sampai) >= $maks) {
            $dari = $sampai->subDays($maks - 1);
        }

        return [$dari, $sampai];
    }
}
