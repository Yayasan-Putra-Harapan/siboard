import type { Page } from '@inertiajs/core';
import AppLayout from '@/Layouts/app-layout';
import SettingsLayout from '@/Layouts/settings/layout';
import { rute } from '@/lib/rute';
import type { BreadcrumbItem } from '@/types';

/**
 * Breadcrumb per halaman (nama komponen Inertia, sama dengan Inertia::render di controller).
 * Layout dipasang otomatis oleh createInertiaApp dan tetap hidup saat pindah halaman
 * (sidebar tidak dirender ulang).
 */
function jejak(nama: string): BreadcrumbItem[] {
    const dasbor = { title: 'Dasbor', href: rute.dasbor };

    const peta: Record<string, BreadcrumbItem[]> = {
        Dasbor: [],
        'Master/Pengguna': [{ title: 'Pengguna', href: rute.pengguna }],
        'Master/Gedung/Index': [{ title: 'Gedung & Area', href: rute.gedung }],
        'Master/Gedung/Area': [
            { title: 'Gedung & Area', href: rute.gedung },
            { title: 'Area geofence', href: '' },
        ],
        'Asrama/KategoriPelanggaran': [
            { title: 'Kategori Pelanggaran', href: rute.kategoriPelanggaran },
        ],
        'Asrama/Pengumuman': [{ title: 'Pengumuman', href: rute.pengumuman }],
        'Presensi/Sesi': [{ title: 'Sesi Presensi', href: rute.sesiPresensi }],
        'Presensi/Index': [{ title: 'Presensi Saya', href: rute.presensi }],
        'Presensi/Pantau': [
            { title: 'Pantau Presensi', href: rute.pantauPresensi },
        ],
        'Presensi/Rekap': [
            { title: 'Rekap Presensi', href: rute.rekapPresensi },
        ],
        'Presensi/HariLibur': [{ title: 'Hari Libur', href: rute.hariLibur }],
        'Asrama/Kamar/Index': [{ title: 'Kamar & Penghuni', href: rute.kamar }],
        'Asrama/Kamar/Show': [
            { title: 'Kamar & Penghuni', href: rute.kamar },
            { title: 'Detail kamar', href: '' },
        ],
        'Asrama/Siswa/Index': [{ title: 'Monitoring Siswa', href: rute.siswa }],
        'Asrama/Siswa/Show': [{ title: 'Profil siswa', href: '' }],
        'Asrama/Pelanggaran/Index': [
            { title: 'Pelanggaran', href: rute.pelanggaran },
        ],
        'Asrama/Pelanggaran/Show': [{ title: 'Detail pelanggaran', href: '' }],
        'Asrama/Kunjungan': [{ title: 'Kunjungan', href: rute.kunjungan }],
        'Asrama/Kesehatan': [{ title: 'Kesehatan', href: rute.kesehatan }],
        'Asrama/Izin': [{ title: 'Perizinan', href: rute.izin }],
        'Pengaturan/Profil': [{ title: 'Profil', href: rute.profil }],
        'Pengaturan/KataSandi': [{ title: 'Kata sandi', href: rute.kataSandi }],
        'Pengaturan/Tampilan': [{ title: 'Tampilan', href: rute.tampilan }],
    };

    const pengaturan = nama.startsWith('Pengaturan/')
        ? [{ title: 'Pengaturan', href: rute.profil }]
        : [];

    return [dasbor, ...pengaturan, ...(peta[nama] ?? [])];
}

/** Layout bawaan setiap halaman: tamu & landing tanpa layout, Pengaturan/* bertingkat. */
export function layoutUntuk(nama: string, page: Page) {
    const auth = page.props.auth as { user: unknown } | undefined;
    const sudahMasuk = Boolean(auth?.user);

    if (nama === 'Auth/Login' || nama === 'Landing' || !sudahMasuk) {
        return null;
    }

    const aplikasi = [AppLayout, { breadcrumbs: jejak(nama) }] as const;

    return nama.startsWith('Pengaturan/')
        ? [aplikasi, SettingsLayout]
        : aplikasi;
}
