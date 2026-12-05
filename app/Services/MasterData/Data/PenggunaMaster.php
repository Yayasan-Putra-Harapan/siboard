<?php

namespace App\Services\MasterData\Data;

/**
 * Satu akun dari GET /users atau POST /auth/login Master Data (UserResource dengan relasi
 * unit, karyawan, siswa). Master Data membuat akun ini otomatis untuk setiap siswa, karyawan,
 * dan orang tua; akun superadmin/operator adalah akun backoffice Master Data.
 *
 * siswa_id terisi tetapi `siswa` null berarti siswanya sudah dihapus (soft delete) di Master Data.
 */
final readonly class PenggunaMaster
{
    public function __construct(
        public int $id,
        public string $nama,
        public ?string $username,
        public string $email,
        /** superadmin, operator, siswa, orang_tua, atau peran utama pegawai (guru, pustakawan, ketua_yayasan, kepala_sekolah, staf, keuangan, administrasi) */
        public string $role,
        public bool $aktif,
        public ?int $unitId,
        public ?string $unitKode,
        public ?string $unitNama,
        public ?string $unitJenjang,
        public ?int $siswaId,
        public ?SiswaMaster $siswa,
        public ?int $karyawanId,
        public ?KaryawanMaster $karyawan,
        public ?int $orangTuaId,
    ) {}

    /** @param array<mixed> $data */
    public static function dariApi(array $data): self
    {
        $unit = Baca::objek($data, 'unit');
        $siswa = Baca::objek($data, 'siswa');
        $karyawan = Baca::objek($data, 'karyawan');

        $siswaMaster = $siswa === null ? null : SiswaMaster::dariApi($siswa);
        $karyawanMaster = $karyawan === null ? null : KaryawanMaster::dariApi($karyawan);

        return new self(
            id: Baca::angkaWajib($data, 'id', 'pengguna'),
            nama: Baca::teksWajib($data, 'name', 'pengguna'),
            username: Baca::teks($data, 'username'),
            email: Baca::teksWajib($data, 'email', 'pengguna'),
            role: strtolower(Baca::teks($data, 'role') ?? ''),
            aktif: Baca::bool($data, 'is_aktif'),
            unitId: Baca::angka($data, 'unit_id') ?? ($unit === null ? null : Baca::angka($unit, 'id')),
            unitKode: $unit === null ? null : Baca::teks($unit, 'kode_unit'),
            unitNama: $unit === null ? null : Baca::teks($unit, 'nama_unit'),
            unitJenjang: $unit === null ? null : Baca::teks($unit, 'jenjang'),
            siswaId: Baca::angka($data, 'siswa_id') ?? $siswaMaster?->id,
            siswa: $siswaMaster,
            karyawanId: Baca::angka($data, 'karyawan_id') ?? $karyawanMaster?->id,
            karyawan: $karyawanMaster,
            orangTuaId: Baca::angka($data, 'orang_tua_id'),
        );
    }

    /** 'siswa', 'karyawan', atau null (akun backoffice / orang tua). */
    public function jenis(): ?string
    {
        return match (true) {
            $this->siswaId !== null => 'siswa',
            $this->karyawanId !== null => 'karyawan',
            default => null,
        };
    }

    /**
     * Bentuk ringkas yang tetap kompatibel dengan UserResource Master Data. Dipakai untuk fixture,
     * sehingga fixture tidak membawa NIK, alamat, atau data orang tua.
     *
     * @return array<string, mixed>
     */
    public function keApi(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->nama,
            'username' => $this->username,
            'email' => $this->email,
            'role' => $this->role,
            'unit_id' => $this->unitId,
            'unit' => $this->unitId === null ? null : [
                'id' => $this->unitId,
                'kode_unit' => $this->unitKode,
                'nama_unit' => $this->unitNama,
                'jenjang' => $this->unitJenjang,
            ],
            'is_aktif' => $this->aktif,
            'karyawan_id' => $this->karyawanId,
            'karyawan' => $this->karyawan?->keApi(),
            'siswa_id' => $this->siswaId,
            'siswa' => $this->siswa?->keApi(),
            'orang_tua_id' => $this->orangTuaId,
        ];
    }
}
