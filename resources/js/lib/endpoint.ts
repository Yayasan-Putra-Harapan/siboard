import type { Method, UrlMethodPair } from '@inertiajs/core';
import { ke } from '@/lib/rute';
import type { ParameterRute } from '@/lib/rute';

/**
 * Aksi tulis antarmuka web (routes/web.php): pasangan metode + URL yang langsung diterima
 * `useForm().submit()` Inertia. Data halaman tidak diambil lewat sini, melainkan dari props.
 */
export type Endpoint = UrlMethodPair;

const e = (
    method: Method,
    nama: string,
    parameter?: ParameterRute,
): Endpoint => ({
    method,
    url: ke(nama, parameter),
});

export const endpoint = {
    auth: {
        login: () => e('post', 'login.store'),
        logout: () => e('post', 'logout'),
        profil: () => e('put', 'profil.update'),
        password: () => e('put', 'kata-sandi.update'),
    },

    pengguna: {
        store: () => e('post', 'pengguna.store'),
        update: (id: number) => e('put', 'pengguna.update', id),
        destroy: (id: number) => e('delete', 'pengguna.destroy', id),
    },
    /** Sinkronisasi tabel cermin dari Master Data (admin). */
    sinkronisasi: {
        jalankan: () => e('post', 'sinkronisasi.store'),
    },
    gedung: {
        store: () => e('post', 'gedung.store'),
        update: (id: number) => e('put', 'gedung.update', id),
        destroy: (id: number) => e('delete', 'gedung.destroy', id),
        area: (id: number) => e('put', 'gedung.area.update', id),
    },
    kamar: {
        store: () => e('post', 'kamar.store'),
        update: (id: number) => e('put', 'kamar.update', id),
        destroy: (id: number) => e('delete', 'kamar.destroy', id),
        tempatkan: (id: number) => e('post', 'penghuni.store', id),
    },
    penghuni: {
        pindah: (id: number) => e('patch', 'penghuni.pindah', id),
        keluar: (id: number) => e('patch', 'penghuni.keluar', id),
    },
    izin: {
        store: () => e('post', 'izin.store'),
        update: (id: number) => e('post', 'izin.update', id),
        dispensasi: () => e('post', 'izin.dispensasi'),
        proses: (id: number, aksi: string) =>
            e('patch', 'izin.proses', { izin: id, aksi }),
    },
    kategoriPelanggaran: {
        store: () => e('post', 'kategori-pelanggaran.store'),
        update: (id: number) => e('put', 'kategori-pelanggaran.update', id),
        destroy: (id: number) =>
            e('delete', 'kategori-pelanggaran.destroy', id),
    },
    pelanggaran: {
        store: () => e('post', 'pelanggaran.store'),
        destroy: (id: number) => e('delete', 'pelanggaran.destroy', id),
        pembinaan: (id: number) => e('post', 'pembinaan.store', id),
    },
    kunjungan: {
        store: () => e('post', 'kunjungan.store'),
        update: (id: number) => e('put', 'kunjungan.update', id),
        proses: (id: number, aksi: 'check-in' | 'check-out' | 'batal') =>
            e('patch', 'kunjungan.proses', { kunjungan: id, aksi }),
    },
    kesehatan: {
        store: () => e('post', 'kesehatan.store'),
        update: (id: number) => e('put', 'kesehatan.update', id),
    },
    pengumuman: {
        store: () => e('post', 'pengumuman.store'),
        update: (id: number) => e('put', 'pengumuman.update', id),
        destroy: (id: number) => e('delete', 'pengumuman.destroy', id),
    },
    /** Presensi GPS milik sendiri (siswa, guru, karyawan). */
    presensi: {
        store: () => e('post', 'presensi.store'),
        /** Koreksi manual petugas (buat/ganti). */
        koreksi: () => e('put', 'presensi.koreksi.store'),
        hapusKoreksi: (id: number) =>
            e('delete', 'presensi.koreksi.destroy', id),
    },
    hariLibur: {
        store: () => e('post', 'presensi.hari-libur.store'),
        update: (id: number) => e('put', 'presensi.hari-libur.update', id),
        destroy: (id: number) => e('delete', 'presensi.hari-libur.destroy', id),
    },
    /** Sesi presensi: jendela waktu & lokasi sah (admin, pengelola). */
    sesiPresensi: {
        store: () => e('post', 'presensi.sesi.store'),
        update: (id: number) => e('put', 'presensi.sesi.update', id),
        destroy: (id: number) => e('delete', 'presensi.sesi.destroy', id),
    },
};
