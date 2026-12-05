import type { Kehadiran, KeadaanSesi } from './presensi';

/** Satu orang di daftar pantau sesi (PantauPresensi::peserta). */
export type PesertaPantau = {
    user: {
        id: number;
        name: string;
        nomor_induk: string | null;
        kategori: string | null;
        kamar: string | null;
    };
    status: Kehadiran;
    status_label: string;
    presensi: {
        waktu: string;
        status_label: string;
        gedung: string | null;
        akurasi: number | null;
    } | null;
    izin: { id: number; jenis_label: string; status_label: string } | null;
    menunggu_izin: boolean;
    koreksi: {
        id: number;
        status: Kehadiran;
        alasan: string;
        oleh: string;
        waktu: string | null;
    } | null;
};

/** GET /presensi/pantau */
export type DataPantau = {
    tanggal: string;
    tanggal_label: string;
    hari_ini: boolean;
    libur: { keterangan: string; kategori: string[] }[];
    daftar_sesi: {
        id: number;
        nama: string;
        jam: string;
        keadaan: KeadaanSesi;
    }[];
    sesi: {
        id: number;
        nama: string;
        jam: string;
        batas_tepat_waktu: string | null;
        peruntukan: 'L' | 'P' | null;
        lokasi: string[];
        keadaan: KeadaanSesi;
        keadaan_label: string;
    } | null;
    ringkasan: { jumlah: Record<Kehadiran, number>; total: number };
    peserta: PesertaPantau[];
    boleh_koreksi: boolean;
    batas_koreksi: string | null;
};

/** Satu baris rekap kehadiran (RekapKehadiran::data). */
export type BarisRekap = {
    id: number;
    name: string;
    nomor_induk: string | null;
    kamar: string | null;
    jumlah: Record<Kehadiran, number>;
    wajib: number;
    hadir: number;
    persen: number | null;
    manual: number;
    alpa: string[];
    /** Matriks harian: status tiap sesi wajib per tanggal (s = id sesi, k = status, m = koreksi manual). */
    harian: Record<string, { s: number; k: Kehadiran; m: boolean }[]>;
};

export type DataRekap = {
    filter: {
        dari: string;
        sampai: string;
        gedung_id: string;
        q: string;
        urut: 'persen' | 'nama' | 'alpa';
        label: string;
    };
    baris: BarisRekap[];
    tanggal: {
        tanggal: string;
        tgl: string;
        hari: string;
        akhir_pekan: boolean;
    }[];
    /** Nama sesi per id (untuk keterangan kotak matriks). */
    sesi: Record<number, string>;
    ringkasan: {
        jumlah: Record<Kehadiran, number>;
        wajib: number;
        hadir: number;
        persen: number | null;
        orang: number;
    };
    opsi: {
        gedung: { value: string; label: string }[];
    };
};
