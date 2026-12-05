export type RoleValue =
    'admin' | 'pengelola' | 'musyrif' | 'guru' | 'karyawan' | 'siswa';

/** Hak akses menu, dihitung backend (Gate) dan dikirim di GET /auth/me. */
export type Can = {
    kelolaPengguna: boolean;
    kelolaAsrama: boolean;
    petugasAsrama: boolean;
    /** Punya kategori presensi: boleh presensi mandiri (menu Presensi Saya). */
    presensi: boolean;
    siswa: boolean;
};

/** Akun yang sedang login (AkunResource). */
export type User = {
    id: number;
    name: string;
    /** Hanya akun lokal; akun Master Data: null (detail di prop `master` halaman Profil). */
    email: string | null;
    role: RoleValue;
    role_label: string;
    /** Hanya siswa yang presensi di SiBoard; pegawai presensi di aplikasi Presensi Pegawai. */
    kategori: 'siswa' | null;
    kategori_label: string | null;
    nomor_induk: string | null;
    jenis_kelamin: 'L' | 'P' | null;
    /** Hanya akun lokal. */
    no_hp: string | null;
    /** master = identitas & kata sandi dikelola Master Data; lokal = akun SiBoard. */
    sumber: SumberData;
    /** Kolom yang tidak boleh diubah di SiBoard (dikelola Master Data). */
    terkunci: string[];
    can: Can;
};

export type SumberData = 'master' | 'lokal';
