<?php

namespace App\Models;

use App\Enums\KategoriPresensi;
use App\Enums\Role;
use App\Enums\StatusMaster;
use App\Exceptions\AksiDitolak;
use App\Services\MasterData\PemetaanPengguna;
use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\HasApiTokens;

/**
 * Akun SiBoard. Ada dua sumber:
 *  - akun Master Data (master_user_id terisi): cermin baca-saja dari users Master Data. Hanya kolom
 *    yang dipakai untuk mencari/memfilter/mengurutkan yang disalin (nama, nomor induk, jenis kelamin,
 *    status). Email, unit, dan nomor HP tidak disimpan; ambil lewat ProfilMasterPengguna. Identitas,
 *    status aktif, dan kata sandi dikelola Master Data; SiBoard hanya mengatur role & kategori.
 *  - akun lokal (master_user_id NULL): akun sistem yang tidak tercatat di Master Data, mis. admin TI.
 *
 * @property int $id
 * @property int|null $master_user_id
 * @property int|null $master_siswa_id
 * @property int|null $master_karyawan_id
 * @property string $name
 * @property string|null $email Hanya akun lokal
 * @property Role $role
 * @property Role|null $peran_master Peran turunan Master Data (siswa/guru/karyawan/musyrif); NULL = akun lokal
 * @property KategoriPresensi|null $kategori
 * @property string|null $nomor_induk
 * @property string|null $jenis_kelamin
 * @property string|null $no_hp Hanya akun lokal
 * @property bool $is_active
 * @property StatusMaster|null $status_master
 * @property CarbonImmutable|null $synced_at
 * @property CarbonImmutable|null $email_verified_at
 * @property string|null $password
 * @property string|null $remember_token
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read PenghuniKamar|null $penempatanAktif
 */
// Kolom cermin Master Data (master_*_id, peran_master, status_master, synced_at) sengaja tidak
// fillable: hanya diisi sinkronisasi lewat forceFill.
#[Fillable(['name', 'email', 'password', 'role', 'kategori', 'nomor_induk', 'jenis_kelamin', 'no_hp', 'is_active'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => Role::class,
            'kategori' => KategoriPresensi::class,
            'is_active' => 'boolean',
            'status_master' => StatusMaster::class,
            'peran_master' => Role::class,
            'synced_at' => 'datetime',
        ];
    }

    /* ------------------------------------------------------------------ Master Data */

    public function dariMaster(): bool
    {
        return $this->master_user_id !== null;
    }

    /**
     * Kolom yang dikelola Master Data dan tidak boleh diubah di SiBoard. Email dan nomor HP akun
     * Master Data tidak disimpan di SiBoard (selalu NULL), jadi juga dikunci.
     *
     * @return list<string>
     */
    public function kolomTerkunci(): array
    {
        if (! $this->dariMaster()) {
            return [];
        }

        return ['name', 'email', 'nomor_induk', 'jenis_kelamin', 'no_hp', 'is_active', 'password'];
    }

    /**
     * Peran yang boleh diberikan admin. Siswa Master Data selalu siswa. Pegawai Master Data: peran
     * dari Master Data (guru/karyawan/musyrif), pengelola, atau admin. Akun lokal baru tidak boleh
     * berperan siswa (siswa wajib berasal dari Master Data); akun siswa lokal lama tetap boleh.
     *
     * @return list<Role>
     */
    public function peranYangBoleh(): array
    {
        if ($this->master_siswa_id !== null) {
            return [Role::Siswa];
        }

        // Pegawai Master Data: peran guru/karyawan/musyrif mengikuti Master Data (terpusat), admin
        // SiBoard hanya bisa menaikkannya menjadi pengelola/admin atau mengembalikannya.
        if ($this->dariMaster()) {
            $master = $this->peran_master ?? (PemetaanPengguna::peranTurunanMaster($this->role) ? $this->role : Role::Karyawan);

            return array_values(array_unique([$master, Role::Pengelola, Role::Admin], SORT_REGULAR));
        }

        if ($this->exists && $this->role === Role::Siswa) {
            return Role::cases();
        }

        $peran = [];
        foreach (Role::cases() as $r) {
            if ($r !== Role::Siswa) {
                $peran[] = $r;
            }
        }

        return $peran;
    }

    /* ------------------------------------------------------------------ relasi */

    /** @return HasMany<PenghuniKamar, $this> */
    public function penempatan(): HasMany
    {
        return $this->hasMany(PenghuniKamar::class);
    }

    /** @return HasOne<PenghuniKamar, $this> */
    public function penempatanAktif(): HasOne
    {
        return $this->hasOne(PenghuniKamar::class)->whereNull('tanggal_keluar');
    }

    /**
     * Gedung yang dibina (khusus musyrif).
     *
     * @return BelongsToMany<Gedung, $this>
     */
    public function gedungBinaan(): BelongsToMany
    {
        return $this->belongsToMany(Gedung::class, 'gedung_musyrif')->withTimestamps();
    }

    /** @return HasMany<Izin, $this> */
    public function izin(): HasMany
    {
        return $this->hasMany(Izin::class, 'siswa_id');
    }

    /** @return HasMany<Pelanggaran, $this> */
    public function pelanggaran(): HasMany
    {
        return $this->hasMany(Pelanggaran::class, 'siswa_id');
    }

    /** @return HasMany<CatatanKesehatan, $this> */
    public function catatanKesehatan(): HasMany
    {
        return $this->hasMany(CatatanKesehatan::class, 'siswa_id');
    }

    /** @return HasMany<Kunjungan, $this> */
    public function kunjungan(): HasMany
    {
        return $this->hasMany(Kunjungan::class, 'siswa_id');
    }

    /* ------------------------------------------------------------------ scope */

    /** @param Builder<User> $query */
    #[Scope]
    protected function siswa(Builder $query): void
    {
        $query->where('role', Role::Siswa);
    }

    /** @param Builder<User> $query */
    #[Scope]
    protected function aktif(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /* ------------------------------------------------------------------ hak akses */

    public function punyaRole(Role ...$roles): bool
    {
        return in_array($this->role, $roles, true);
    }

    /**
     * Query siswa yang boleh dilihat pengguna ini:
     * admin & pengelola = semua siswa, musyrif = siswa yang sedang menghuni gedung binaannya,
     * siswa = dirinya sendiri, peran lain = tidak ada.
     *
     * @return Builder<User>
     */
    public function siswaTerlihat(): Builder
    {
        $query = User::query()->where('role', Role::Siswa);

        return match (true) {
            $this->role->lihatSemuaSiswa() => $query,
            $this->role === Role::Musyrif => $query->whereHas(
                'penempatanAktif.kamar',
                fn (Builder $kamar) => $kamar->whereIn('gedung_id', $this->gedungBinaan()->select('gedung.id')),
            ),
            $this->role === Role::Siswa => $query->whereKey($this->id),
            default => $query->whereRaw('1 = 0'),
        };
    }

    /**
     * Akun dengan riwayat data asrama tidak boleh dihapus, hanya dinonaktifkan.
     * Setiap tabel baru yang mereferensikan users (mis. presensi) perlu ditambahkan di sini.
     */
    public function punyaRiwayat(): bool
    {
        $rujukan = [
            'penghuni_kamar' => ['user_id'],
            'izin' => ['siswa_id', 'diajukan_oleh', 'diproses_oleh'],
            'pelanggaran' => ['siswa_id', 'dicatat_oleh'],
            'pembinaan' => ['ditangani_oleh'],
            'kunjungan' => ['siswa_id', 'dicatat_oleh'],
            'catatan_kesehatan' => ['siswa_id', 'dicatat_oleh'],
            'pengumuman' => ['penulis_id'],
            'presensi' => ['user_id'],
            'koreksi_kehadiran' => ['user_id', 'dicatat_oleh'],
        ];

        foreach ($rujukan as $tabel => $kolom) {
            $ada = DB::table($tabel)
                ->where(function ($q) use ($kolom) {
                    foreach ($kolom as $k) {
                        $q->orWhere($k, $this->id);
                    }
                })
                ->exists();

            if ($ada) {
                return true;
            }
        }

        return false;
    }

    public function bolehMelihatSiswa(User|int $siswa): bool
    {
        $id = $siswa instanceof User ? $siswa->id : $siswa;

        return $this->siswaTerlihat()->whereKey($id)->exists();
    }

    /** Hentikan aksi (403) bila siswa tidak termasuk siswa yang boleh dilihat pengguna ini. */
    public function pastikanBolehMelihatSiswa(User|int $siswa): void
    {
        if (! $this->bolehMelihatSiswa($siswa)) {
            throw AksiDitolak::terlarang($this->role->petugasAsrama()
                ? 'Siswa ini di luar wilayah binaan Anda.'
                : 'Anda hanya dapat melihat data Anda sendiri.');
        }
    }
}
