<?php

namespace App\Services\MasterData\Data;

/**
 * Bagian KaryawanResource Master Data yang dibutuhkan SiBoard (NIK & alamat tidak dibaca).
 *
 * Sejak 2026-12-04 guru dan karyawan dikelola terpisah di Master Data (menu Guru & menu Karyawan),
 * tetapi tetap satu tabel `karyawan`. Satu pegawai bisa punya beberapa peran (`roles`, mis.
 * ["staf", "guru"]); `role` adalah peran utamanya. Respons lama tanpa `roles` dibaca sebagai [role].
 */
final readonly class KaryawanMaster
{
    public const PERAN_GURU = 'guru';

    /** Pembina asrama (sejak 2026-12-05). Pegawai dengan peran ini otomatis menjadi musyrif di SiBoard. */
    public const PERAN_MUSYRIF = 'musyrif';

    /**
     * @param  list<string>  $peranDaftar  semua peran: guru, musyrif, pustakawan, ketua_yayasan, kepala_sekolah, staf
     */
    public function __construct(
        public int $id,
        public ?string $nip,
        public ?string $nuptk,
        public string $nama,
        public ?string $jenisKelamin,
        /** Peran utama. */
        public string $peran,
        public ?string $telepon,
        public bool $aktif,
        public array $peranDaftar = [],
    ) {}

    /** @param array<mixed> $data */
    public static function dariApi(array $data): self
    {
        $peran = strtolower(Baca::teks($data, 'role') ?? '');

        return new self(
            id: Baca::angkaWajib($data, 'id', 'karyawan'),
            nip: Baca::teks($data, 'nip'),
            nuptk: Baca::teks($data, 'nuptk'),
            nama: Baca::teksWajib($data, 'nama', 'karyawan'),
            jenisKelamin: Baca::jenisKelamin(Baca::teks($data, 'jenis_kelamin')),
            peran: $peran,
            telepon: Baca::teks($data, 'telepon'),
            aktif: Baca::bool($data, 'is_aktif', true),
            peranDaftar: self::daftarPeran($data['roles'] ?? null, $peran),
        );
    }

    /** Guru bila salah satu perannya guru, walaupun peran utamanya bukan guru (mis. staf yang juga mengajar). */
    public function guru(): bool
    {
        return in_array(self::PERAN_GURU, $this->peranDaftar, true);
    }

    /** Musyrif bila salah satu perannya musyrif (mis. guru yang juga membina asrama). */
    public function musyrif(): bool
    {
        return in_array(self::PERAN_MUSYRIF, $this->peranDaftar, true);
    }

    /** NIP, lalu NUPTK. NIK tidak dipakai karena data kependudukan. */
    public function nomorInduk(): ?string
    {
        return $this->nip ?? $this->nuptk;
    }

    /** @return array<string, mixed> */
    public function keApi(): array
    {
        return [
            'id' => $this->id,
            'nip' => $this->nip,
            'nuptk' => $this->nuptk,
            'nama' => $this->nama,
            'jenis_kelamin' => $this->jenisKelamin,
            'role' => $this->peran,
            'roles' => $this->peranDaftar,
            'telepon' => $this->telepon,
            'is_aktif' => $this->aktif,
        ];
    }

    /**
     * `roles` dari API (daftar teks); kosong/tidak ada = [peran utama]. Peran utama selalu ikut.
     *
     * @return list<string>
     */
    public static function daftarPeran(mixed $roles, string $utama): array
    {
        $daftar = [];

        foreach (is_array($roles) ? $roles : [] as $r) {
            if (is_string($r) && trim($r) !== '') {
                $daftar[] = strtolower(trim($r));
            }
        }

        if ($utama !== '') {
            array_unshift($daftar, $utama);
        }

        return array_values(array_unique($daftar));
    }
}
