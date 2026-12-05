/**
 * Alamat halaman (dipakai <Link href>), dibuat dari nama route Laravel lewat Ziggy
 * (lihat routes/web.php). Semua alamat relatif agar bisa dibandingkan dengan URL halaman.
 */

export type ParameterRute = Record<string, string | number> | string | number;

/** URL relatif dari nama route Laravel. */
export function ke(nama: string, parameter?: ParameterRute): string {
    if (parameter === undefined) {
        return route(nama, undefined, false);
    }

    return typeof parameter === 'object'
        ? route(nama, parameter, false)
        : route(nama, parameter, false);
}

export const rute = {
    get login() {
        return ke('login');
    },
    get dasbor() {
        return ke('dasbor');
    },

    get pengguna() {
        return ke('pengguna.index');
    },
    get gedung() {
        return ke('gedung.index');
    },
    areaGedung: (id: number | string) => ke('gedung.area', id),

    get kamar() {
        return ke('kamar.index');
    },
    detailKamar: (id: number | string) => ke('kamar.show', id),
    get siswa() {
        return ke('siswa.index');
    },
    profilSiswa: (id: number | string) => ke('siswa.show', id),
    get izin() {
        return ke('izin.index');
    },
    get pelanggaran() {
        return ke('pelanggaran.index');
    },
    detailPelanggaran: (id: number | string) => ke('pelanggaran.show', id),
    get kategoriPelanggaran() {
        return ke('kategori-pelanggaran.index');
    },
    get kunjungan() {
        return ke('kunjungan.index');
    },
    get kesehatan() {
        return ke('kesehatan.index');
    },
    get pengumuman() {
        return ke('pengumuman.index');
    },
    get presensi() {
        return ke('presensi.index');
    },
    get pantauPresensi() {
        return ke('presensi.pantau');
    },
    get rekapPresensi() {
        return ke('presensi.rekap');
    },
    get eksporRekapPresensi() {
        return ke('presensi.rekap.ekspor');
    },
    get hariLibur() {
        return ke('presensi.hari-libur.index');
    },
    get sesiPresensi() {
        return ke('presensi.sesi.index');
    },

    get profil() {
        return ke('profil.edit');
    },
    get kataSandi() {
        return ke('kata-sandi.edit');
    },
    get tampilan() {
        return ke('tampilan');
    },
};
