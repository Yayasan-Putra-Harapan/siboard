/** Isi <Select> / pencarian dari server ({value, label}). */
export type Opsi = {
    value: string;
    label: string;
};

/** Informasi halaman pada respons berpaginasi Laravel. */
export type MetaHalaman = {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
};

/** Respons daftar berpaginasi dari Laravel API Resource collection. */
export type Paginated<T> = {
    data: T[];
    links: {
        first: string | null;
        last: string | null;
        prev: string | null;
        next: string | null;
    };
    meta: MetaHalaman;
};

/** Respons daftar tanpa paginasi: {"data": [...]}. */
export type Daftar<T> = { data: T[] };

/** Respons resource tunggal: {"data": {...}}. */
export type Tunggal<T> = { data: T };

/** Respons aksi yang mengubah data: {"message": "...", "data"?: {...}}. */
export type HasilAksi<T = unknown> = { message: string; data?: T };

/** Ringkasan siswa yang disisipkan banyak resource (SiswaRingkasResource). */
export type RingkasSiswa = {
    id: number;
    name: string;
    nomor_induk: string | null;
    kamar: string | null;
};

/** GET /referensi: daftar nilai tetap (enum) untuk isian pilihan. */
export type Referensi = {
    role: Opsi[];
    jenisGedung: Opsi[];
    jenisIzin: Opsi[];
    statusIzin: Opsi[];
    tingkatPelanggaran: Opsi[];
    statusPembinaan: Opsi[];
    statusKunjungan: Opsi[];
    statusKesehatan: Opsi[];
    hubunganPengunjung: Opsi[];
    /** Status akun cermin menurut Master Data (aktif, lulus, mutasi, ...). */
    statusMaster: Opsi[];
    /** Hari ISO-8601 untuk sesi presensi: value "1" = Senin ... "7" = Minggu. */
    hari: (Opsi & { singkat: string })[];
    /** Keadaan jendela sesi: belum_dibuka / dibuka / ditutup. */
    keadaanSesi: Opsi[];
    /** master / lokal */
    sumberData: Opsi[];
    masterData: { webUrl: string };
};

/** Jumlah hasil satu bagian sinkronisasi (dibuat, diperbarui, dinonaktifkan, konflik, ...). */
export type RingkasanBagian = {
    jumlah: Record<string, number>;
    konflik: string[];
};

/** GET/POST /sinkronisasi (RiwayatSinkronisasiResource). */
export type RiwayatSinkronisasi = {
    id: number;
    status: 'berjalan' | 'sukses' | 'gagal';
    status_label: string;
    sumber: 'http' | 'fake';
    pemicu: string;
    pemicu_label: string;
    dipicu_oleh: { id: number; name: string } | null;
    bagian: string[];
    ringkasan: Record<string, RingkasanBagian> | null;
    pesan: string | null;
    mulai_at: string;
    selesai_at: string | null;
    durasi_detik: number | null;
};

export type InfoSinkronisasi = {
    data: RiwayatSinkronisasi[];
    meta: {
        sumber: 'http' | 'fake';
        server: string | null;
        token_terpasang: boolean;
        jadwal: string;
        berjalan: boolean;
        terakhir_sukses_at: string | null;
        jumlah: { pengguna_master: number; pengguna_lokal: number };
    };
};

/**
 * Detail akun Master Data yang tidak disalin ke SiBoard (ProfilMasterPengguna), diambil dari API
 * Master Data setiap kali dibuka. Dikirim sebagai deferred prop `master`.
 */
export type ProfilMaster = {
    status: 'ada' | 'lokal' | 'tidak_ditemukan' | 'gagal';
    pesan: string | null;
    data: {
        jenis: 'siswa' | 'karyawan';
        unit: string | null;
        no_hp: string | null;
        email: string | null;
        tempat_lahir: string | null;
        tanggal_lahir: string | null;
        angkatan: number | null;
        status_kepegawaian: string | null;
        foto_url: string | null;
        /** Peran pegawai di Master Data, mis. ["Guru", "Pustakawan"]. Kosong untuk siswa. */
        peran: string[];
        orang_tua: {
            nama_ayah: string | null;
            nama_ibu: string | null;
            nama_wali: string | null;
            hubungan_wali: string | null;
            telepon: string | null;
        } | null;
    } | null;
};
