<?php

namespace App\Services\MasterData\Data;

/**
 * Bagian SiswaResource Master Data yang dibutuhkan SiBoard. NIK, alamat, tanggal lahir, dan data
 * orang tua sengaja tidak dibaca (tidak dibutuhkan operasional asrama).
 */
final readonly class SiswaMaster
{
    public function __construct(
        public int $id,
        public string $nisn,
        public ?string $nis,
        public string $nama,
        public ?string $jenisKelamin,
        /** aktif, lulus, mutasi, keluar */
        public string $status,
        public ?int $angkatan,
    ) {}

    /** @param array<mixed> $data */
    public static function dariApi(array $data): self
    {
        return new self(
            id: Baca::angkaWajib($data, 'id', 'siswa'),
            nisn: Baca::teksWajib($data, 'nisn', 'siswa'),
            nis: Baca::teks($data, 'nis'),
            nama: Baca::teksWajib($data, 'nama_lengkap', 'siswa'),
            jenisKelamin: Baca::jenisKelamin(Baca::teks($data, 'jenis_kelamin')),
            status: strtolower(Baca::teks($data, 'status') ?? 'aktif'),
            angkatan: Baca::angka($data, 'angkatan'),
        );
    }

    /** @return array<string, mixed> */
    public function keApi(): array
    {
        return [
            'id' => $this->id,
            'nisn' => $this->nisn,
            'nis' => $this->nis,
            'nama_lengkap' => $this->nama,
            'jenis_kelamin' => $this->jenisKelamin,
            'angkatan' => $this->angkatan,
            'status' => $this->status,
        ];
    }
}
