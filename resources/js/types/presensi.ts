/** Titik [lat, lng] (urutan Leaflet), sama dengan kolom gedung.poligon. */
export type Titik = [number, number];

/** Status kehadiran satu sesi (App\Enums\Kehadiran). */
export type Kehadiran =
    'tepat_waktu' | 'terlambat' | 'hadir' | 'izin' | 'sakit' | 'alpa' | 'belum';

export type KeadaanSesi = 'belum_dibuka' | 'dibuka' | 'ditutup';

/** Gedung berpoligon yang sah untuk presensi sesi. */
export type AreaSesi = { id: number; nama: string; poligon: Titik[] };

/** Kartu sesi hari ini (LayananPresensi::hariIni). */
export type KartuSesi = {
    id: number;
    nama: string;
    keterangan: string | null;
    jam_mulai: string;
    jam_selesai: string;
    batas_tepat_waktu: string | null;
    peruntukan: 'L' | 'P' | null;
    lokasi: string[];
    area: AreaSesi[];
    keadaan: KeadaanSesi;
    keadaan_label: string;
    status: Kehadiran;
    status_label: string;
    presensi: {
        id: number;
        waktu: string;
        status: Kehadiran;
        status_label: string;
        gedung: string | null;
        akurasi: number | null;
    } | null;
    /** Izin yang memaafkan sesi ini, atau pengajuan yang menunggu (lihat menunggu_izin). */
    izin: {
        id: number;
        jenis: 'keluar' | 'pulang' | 'sakit' | 'dispensasi';
        jenis_label: string;
        status: string;
        status_label: string;
    } | null;
    menunggu_izin: boolean;
    bisa_presensi: boolean;
    bisa_izin: boolean;
};

/** Riwayat satu bulan (LayananPresensi::riwayat). */
export type RiwayatPresensi = {
    bulan: string;
    label: string;
    sebelumnya: string | null;
    berikutnya: string | null;
    hari: {
        tanggal: string;
        label: string;
        sesi: {
            sesi_id: number;
            nama: string;
            jam: string;
            status: Kehadiran;
            status_label: string;
            waktu: string | null;
            izin: string | null;
            menunggu_izin: boolean;
        }[];
    }[];
    ringkasan: {
        jumlah: Record<Kehadiran, number>;
        wajib: number;
        hadir: number;
        persen: number | null;
    };
};
