<?php

namespace App\Services\MasterData\Data;

/**
 * Detail satu siswa (GET siswa/{id}) atau pegawai (GET karyawan/{id}) di Master Data, untuk
 * DITAMPILKAN saja. Tidak pernah disimpan ke database SiBoard.
 *
 * Hanya field yang dibutuhkan asrama yang dibaca. NIK, nomor KK, alamat, pekerjaan, dan penghasilan
 * sengaja diabaikan.
 */
final readonly class ProfilMaster
{
    /**
     * @param  'siswa'|'karyawan'  $jenis
     * @param  array{nama_ayah: string|null, nama_ibu: string|null, nama_wali: string|null, hubungan_wali: string|null, telepon: string|null}|null  $orangTua
     * @param  list<string>  $peran  label peran pegawai di Master Data, mis. ["Guru", "Pustakawan"]
     */
    public function __construct(
        public string $jenis,
        public ?string $unit,
        public ?string $noHp,
        public ?string $email,
        public ?string $tempatLahir,
        public ?string $tanggalLahir,
        public ?int $angkatan,
        public ?string $statusKepegawaian,
        public ?string $fotoUrl,
        public ?array $orangTua,
        public array $peran = [],
    ) {}

    /** @param array<mixed> $data SiswaResource (+ unit, orang_tua) */
    public static function dariSiswa(array $data): self
    {
        $ortu = Baca::objek($data, 'orang_tua');

        return new self(
            jenis: 'siswa',
            unit: self::unit($data),
            noHp: Baca::teks($data, 'no_hp'),
            email: null,
            tempatLahir: Baca::teks($data, 'tempat_lahir'),
            tanggalLahir: Baca::teks($data, 'tanggal_lahir'),
            angkatan: Baca::angka($data, 'angkatan'),
            statusKepegawaian: null,
            fotoUrl: Baca::teks($data, 'foto_url'),
            orangTua: $ortu === null ? null : [
                'nama_ayah' => Baca::teks($ortu, 'nama_ayah'),
                'nama_ibu' => Baca::teks($ortu, 'nama_ibu'),
                'nama_wali' => Baca::teks($ortu, 'nama_wali'),
                'hubungan_wali' => Baca::teks($ortu, 'hubungan_wali'),
                'telepon' => Baca::teks($ortu, 'telepon'),
            ],
        );
    }

    /** @param array<mixed> $data KaryawanResource (+ unit, roles) */
    public static function dariKaryawan(array $data): self
    {
        return new self(
            jenis: 'karyawan',
            unit: self::unit($data),
            noHp: Baca::teks($data, 'telepon'),
            email: Baca::teks($data, 'email'),
            tempatLahir: Baca::teks($data, 'tempat_lahir'),
            tanggalLahir: Baca::teks($data, 'tanggal_lahir'),
            angkatan: null,
            statusKepegawaian: Baca::teks($data, 'status_kepegawaian'),
            fotoUrl: Baca::teks($data, 'foto_url'),
            orangTua: null,
            peran: array_map(
                fn (string $r) => ucwords(str_replace('_', ' ', $r)),
                KaryawanMaster::daftarPeran($data['roles'] ?? null, strtolower(Baca::teks($data, 'role') ?? '')),
            ),
        );
    }

    /** @return array<string, mixed> */
    public function keArray(): array
    {
        return [
            'jenis' => $this->jenis,
            'unit' => $this->unit,
            'no_hp' => $this->noHp,
            'email' => $this->email,
            'tempat_lahir' => $this->tempatLahir,
            'tanggal_lahir' => $this->tanggalLahir,
            'angkatan' => $this->angkatan,
            'status_kepegawaian' => $this->statusKepegawaian,
            'foto_url' => $this->fotoUrl,
            'orang_tua' => $this->orangTua,
            'peran' => $this->peran,
        ];
    }

    /** @param array<mixed> $data */
    private static function unit(array $data): ?string
    {
        $unit = Baca::objek($data, 'unit');

        return $unit === null ? null : Baca::teks($unit, 'nama_unit');
    }
}
