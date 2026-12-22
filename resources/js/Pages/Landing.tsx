import { Head, Link } from '@inertiajs/react';
import {
    ArrowRight,
    BedDouble,
    Building2,
    ClipboardCheck,
    DoorOpen,
    HeartPulse,
    MapPinCheckInside,
    Menu,
    Moon,
    ShieldCheck,
    Sun,
    X,
} from 'lucide-react';
import { useState } from 'react';
import { useAppearance } from '@/hooks/use-appearance';
import { useAkunAtauNull } from '@/hooks/use-auth';
import { rute } from '@/lib/rute';

const LAYANAN_UTAMA = [
    {
        judul: 'Presensi Berbasis Lokasi',
        deskripsi:
            'Sesi presensi terjadwal dengan verifikasi area gedung asrama secara akurat dan transparan.',
        ikon: MapPinCheckInside,
        label: 'Geofence GPS',
    },
    {
        judul: 'Perizinan & Dispensasi',
        deskripsi:
            'Pengajuan izin keluar atau pulang secara digital lengkap dengan unggah bukti dan alur persetujuan.',
        ikon: DoorOpen,
        label: 'Alur Digital',
    },
    {
        judul: 'Manajemen Kamar & Penghuni',
        deskripsi:
            'Penataan kapasitas gedung, penempatan kamar siswa, serta pencatatan perpindahan penghuni yang terstruktur.',
        ikon: BedDouble,
        label: 'Hunian Asrama',
    },
    {
        judul: 'Pembinaan, Kesehatan & Kunjungan',
        deskripsi:
            'Pemantauan catatan kesehatan, pembinaan kedisiplinan siswa, serta jadwal kunjungan wali di asrama.',
        ikon: HeartPulse,
        label: 'Peduli Siswa',
    },
] as const;

const KEUNGGULAN = [
    {
        judul: 'Terintegrasi Master Data',
        deskripsi:
            'Data siswa, pendamping, dan gedung asrama tersinkronisasi langsung dengan sistem Master Data Yayasan Putra Harapan.',
        ikon: Building2,
    },
    {
        judul: 'Lingkungan Asrama Kondusif',
        deskripsi:
            'Mendukung pembinaan karakter, ketertiban jadwal harian, dan kenyamanan hunian siswa di lingkungan boarding.',
        ikon: ShieldCheck,
    },
    {
        judul: 'Pemantauan Real-Time',
        deskripsi:
            'Kehadiran harian, status perizinan, dan pengumuman penting asrama terpantau rapi dalam satu dasbor.',
        ikon: ClipboardCheck,
    },
] as const;

const LANGKAH_MULAI = [
    {
        nomor: '01',
        judul: 'Masuk dengan Akun Yayasan',
        deskripsi:
            'Gunakan akun resmi yang terdaftar pada Master Data Yayasan Putra Harapan untuk mengakses portal.',
    },
    {
        nomor: '02',
        judul: 'Akses Layanan Boarding',
        deskripsi:
            'Nikmati layanan presensi terjadwal, pengajuan izin, informasi kamar, hingga pengumuman asrama.',
    },
    {
        nomor: '03',
        judul: 'Pantau Aktivitas Harian',
        deskripsi:
            'Seluruh riwayat kehadiran, perizinan, dan rekapitulasi aktivitas asrama tercatat secara otomatis.',
    },
] as const;

const TAHUN_SEKARANG = new Date().getFullYear();

export default function Landing() {
    const user = useAkunAtauNull();
    const { resolvedAppearance, updateAppearance } = useAppearance();
    const [menuTerbuka, setMenuTerbuka] = useState(false);

    const tujuanUtama = user ? rute.dasbor : rute.login;
    const labelUtama = user ? 'Buka Dasbor' : 'Masuk ke SIBoard';

    const toggleTema = () => {
        updateAppearance(resolvedAppearance === 'dark' ? 'light' : 'dark');
    };

    const scrollKe = (
        e: React.MouseEvent<HTMLAnchorElement>,
        id: string,
    ) => {
        e.preventDefault();
        setMenuTerbuka(false);
        const target = document.getElementById(id);
        if (target) {
            target.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
    };

    return (
        <div className="min-h-screen bg-white text-[#0F2143] antialiased selection:bg-[#25539E]/15 selection:text-[#14274E] dark:bg-[#08101F] dark:text-slate-100 dark:selection:bg-sky-400/20 dark:selection:text-sky-200">
            <Head title="Sistem Informasi Boarding Putra Harapan" />

            {/* Navbar */}
            <header className="sticky top-0 z-50 border-b border-[#DCE7F7]/80 bg-white/90 backdrop-blur-md dark:border-white/10 dark:bg-[#091224]/90">
                <div className="mx-auto flex h-16 max-w-7xl items-center justify-between px-4 sm:px-6 lg:px-8">
                    <Link
                        href="/"
                        className="flex items-center gap-3 focus-visible:outline-none"
                    >
                        <img
                            src="/asset/logoyayasan.png"
                            alt="Logo Yayasan Putra Harapan"
                            className="h-9 w-9 rounded-lg object-contain"
                        />
                        <div className="leading-tight">
                            <span className="block text-base font-bold tracking-tight text-[#0F2143] dark:text-white">
                                SIBoard
                            </span>
                            <span className="block text-[11px] font-medium text-slate-500 dark:text-sky-200/70">
                                Yayasan Putra Harapan
                            </span>
                        </div>
                    </Link>

                    <nav className="hidden items-center gap-7 text-sm font-medium text-slate-600 md:flex dark:text-slate-300">
                        <a
                            href="#tentang"
                            onClick={(e) => scrollKe(e, 'tentang')}
                            className="transition-colors hover:text-[#25539E] dark:hover:text-sky-300"
                        >
                            Tentang
                        </a>
                        <a
                            href="#layanan"
                            onClick={(e) => scrollKe(e, 'layanan')}
                            className="transition-colors hover:text-[#25539E] dark:hover:text-sky-300"
                        >
                            Layanan
                        </a>
                        <a
                            href="#cara-mulai"
                            onClick={(e) => scrollKe(e, 'cara-mulai')}
                            className="transition-colors hover:text-[#25539E] dark:hover:text-sky-300"
                        >
                            Cara mulai
                        </a>
                    </nav>

                    <div className="flex items-center gap-2.5">
                        <button
                            type="button"
                            onClick={toggleTema}
                            aria-label={
                                resolvedAppearance === 'dark'
                                    ? 'Aktifkan mode terang'
                                    : 'Aktifkan mode gelap'
                            }
                            className="inline-flex h-9 w-9 cursor-pointer items-center justify-center rounded-full border border-[#DCE7F7] bg-[#F7FAFE] text-[#14274E] transition-colors hover:bg-[#EEF4FC] dark:border-white/15 dark:bg-[#101F3A] dark:text-sky-200 dark:hover:bg-[#173468]"
                        >
                            {resolvedAppearance === 'dark' ? (
                                <Sun className="size-4" />
                            ) : (
                                <Moon className="size-4" />
                            )}
                        </button>

                        <Link
                            href={tujuanUtama}
                            className="hidden items-center gap-2 rounded-full bg-[#14274E] px-4.5 py-2 text-sm font-semibold text-white shadow-sm transition-all hover:-translate-y-0.5 hover:bg-[#25539E] sm:inline-flex dark:bg-[#25539E] dark:hover:bg-[#2E62B4]"
                        >
                            <span>{labelUtama}</span>
                            <ArrowRight className="size-4" />
                        </Link>

                        <button
                            type="button"
                            onClick={() => setMenuTerbuka((v) => !v)}
                            aria-label="Buka menu navigasi"
                            className="inline-flex h-9 w-9 cursor-pointer items-center justify-center rounded-full border border-[#DCE7F7] bg-[#F7FAFE] text-[#14274E] md:hidden dark:border-white/15 dark:bg-[#101F3A] dark:text-sky-200"
                        >
                            {menuTerbuka ? (
                                <X className="size-4" />
                            ) : (
                                <Menu className="size-4" />
                            )}
                        </button>
                    </div>
                </div>

                {/* Mobile Menu */}
                {menuTerbuka && (
                    <div className="border-t border-[#DCE7F7] bg-white px-4 py-4 md:hidden dark:border-white/10 dark:bg-[#091224]">
                        <div className="flex flex-col gap-3 text-sm font-medium text-slate-700 dark:text-slate-200">
                            <a
                                href="#tentang"
                                onClick={(e) => scrollKe(e, 'tentang')}
                                className="rounded-lg px-2 py-1.5 hover:bg-[#EEF4FC] dark:hover:bg-[#101F3A]"
                            >
                                Tentang
                            </a>
                            <a
                                href="#layanan"
                                onClick={(e) => scrollKe(e, 'layanan')}
                                className="rounded-lg px-2 py-1.5 hover:bg-[#EEF4FC] dark:hover:bg-[#101F3A]"
                            >
                                Layanan
                            </a>
                            <a
                                href="#cara-mulai"
                                onClick={(e) => scrollKe(e, 'cara-mulai')}
                                className="rounded-lg px-2 py-1.5 hover:bg-[#EEF4FC] dark:hover:bg-[#101F3A]"
                            >
                                Cara mulai
                            </a>
                            <Link
                                href={tujuanUtama}
                                className="mt-1 inline-flex items-center justify-center gap-2 rounded-full bg-[#14274E] px-4 py-2.5 text-sm font-semibold text-white dark:bg-[#25539E]"
                            >
                                <span>{labelUtama}</span>
                                <ArrowRight className="size-4" />
                            </Link>
                        </div>
                    </div>
                )}
            </header>

            {/* Hero Section (Teks di tengah dengan latar foto boarding blur & efek glass modern) */}
            <section className="relative overflow-hidden py-20 sm:py-28 lg:py-32">
                {/* Latar foto boarding full-bleed dengan blur halus */}
                <div
                    aria-hidden="true"
                    className="pointer-events-none absolute inset-0"
                >
                    <img
                        src="/asset/boarding.jpeg"
                        alt=""
                        className="h-full w-full scale-105 object-cover object-center blur-[3px]"
                    />
                    {/* Overlay atmosferik terang & gelap agar teks tengah tetap tajam */}
                    <div className="absolute inset-0 bg-gradient-to-b from-[#FAFBFD]/88 via-[#EEF4FC]/80 to-white/95 backdrop-blur-[2px] dark:from-[#08101F]/88 dark:via-[#0B162C]/82 dark:to-[#08101F]/96" />
                    {/* Aksen cahaya dekoratif */}
                    <div className="absolute -top-24 left-1/2 h-80 w-[42rem] -translate-x-1/2 rounded-full bg-[#25539E]/12 blur-3xl dark:bg-sky-400/15" />
                    <div className="absolute bottom-0 left-1/2 h-56 w-[32rem] -translate-x-1/2 rounded-full bg-[#F4C453]/15 blur-3xl dark:bg-[#F4C453]/8" />
                </div>

                <div className="relative mx-auto max-w-5xl px-4 text-center sm:px-6 lg:px-8">
                    <span className="inline-flex items-center gap-2 rounded-full border border-[#DCE7F7] bg-white/85 px-4 py-1.5 text-xs font-semibold text-[#25539E] shadow-xs backdrop-blur-md dark:border-white/15 dark:bg-[#101F3A]/80 dark:text-sky-300">
                        <ShieldCheck className="size-3.5 text-[#F4C453]" />
                        Sistem Informasi Asrama • Putra Harapan
                    </span>

                    <h1 className="mx-auto mt-6 max-w-3xl text-4xl leading-[1.14] font-bold tracking-tight text-[#0F2143] sm:text-5xl lg:text-[3.5rem] dark:text-white">
                        Layanan Boarding dalam{' '}
                        <span className="text-[#25539E] italic dark:text-sky-300">
                            Satu Portal Terpadu
                        </span>
                    </h1>

                    <p className="mx-auto mt-5 max-w-2xl text-base leading-relaxed text-slate-600 sm:text-lg dark:text-slate-300">
                        SIBoard adalah portal terpadu asrama Yayasan Putra
                        Harapan yang memudahkan siswa untuk melakukan presensi,
                        mengajukan izin, dan melihat jadwal kegiatan, sekaligus
                        mendukung pengelolaan kamar serta pembinaan asrama secara
                        rapi.
                    </p>

                    <div className="mt-9 flex flex-wrap items-center justify-center gap-3.5">
                        <Link
                            href={tujuanUtama}
                            className="inline-flex items-center gap-2 rounded-full bg-[#14274E] px-6.5 py-3.5 text-sm font-semibold text-white shadow-lg shadow-[#14274E]/15 transition-all hover:-translate-y-0.5 hover:bg-[#25539E] focus-visible:ring-2 focus-visible:ring-[#25539E] focus-visible:outline-none dark:bg-[#25539E] dark:shadow-none dark:hover:bg-[#2E62B4]"
                        >
                            <span>
                                {user
                                    ? 'Buka Dasbor'
                                    : 'Mulai Akses Layanan'}
                            </span>
                            <ArrowRight className="size-4" />
                        </Link>

                        <a
                            href="#layanan"
                            onClick={(e) => scrollKe(e, 'layanan')}
                            className="inline-flex items-center gap-2 rounded-full border border-[#DCE7F7] bg-white/85 px-6.5 py-3.5 text-sm font-semibold text-[#14274E] shadow-xs backdrop-blur-md transition-colors hover:bg-[#EEF4FC] dark:border-white/15 dark:bg-[#101F3A]/80 dark:text-sky-100 dark:hover:bg-[#173468]"
                        >
                            <span>Lihat Layanan</span>
                        </a>
                    </div>

                    {/* Kartu sorotan glassmorphic */}
                    <div className="mx-auto mt-14 grid max-w-3xl grid-cols-1 gap-3.5 sm:grid-cols-3">
                        <div className="flex items-center gap-3 rounded-2xl border border-[#DCE7F7]/90 bg-white/80 p-4 text-left shadow-sm backdrop-blur-md dark:border-white/12 dark:bg-[#0F1B33]/75">
                            <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-[#EEF4FC] dark:bg-[#173468]">
                                <MapPinCheckInside className="size-5 text-[#25539E] dark:text-sky-300" />
                            </div>
                            <div>
                                <p className="text-xs font-bold text-[#0F2143] dark:text-white">
                                    Presensi Geofence
                                </p>
                                <p className="text-[11px] text-slate-500 dark:text-slate-400">
                                    Sesi & area gedung sah
                                </p>
                            </div>
                        </div>

                        <div className="flex items-center gap-3 rounded-2xl border border-[#DCE7F7]/90 bg-white/80 p-4 text-left shadow-sm backdrop-blur-md dark:border-white/12 dark:bg-[#0F1B33]/75">
                            <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-[#EEF4FC] dark:bg-[#173468]">
                                <DoorOpen className="size-5 text-[#25539E] dark:text-sky-300" />
                            </div>
                            <div>
                                <p className="text-xs font-bold text-[#0F2143] dark:text-white">
                                    Perizinan Digital
                                </p>
                                <p className="text-[11px] text-slate-500 dark:text-slate-400">
                                    Izin keluar & kunjungan
                                </p>
                            </div>
                        </div>

                        <div className="flex items-center gap-3 rounded-2xl border border-[#DCE7F7]/90 bg-white/80 p-4 text-left shadow-sm backdrop-blur-md dark:border-white/12 dark:bg-[#0F1B33]/75">
                            <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-[#EEF4FC] dark:bg-[#173468]">
                                <Building2 className="size-5 text-[#25539E] dark:text-sky-300" />
                            </div>
                            <div>
                                <p className="text-xs font-bold text-[#0F2143] dark:text-white">
                                    Terhubung Master Data
                                </p>
                                <p className="text-[11px] text-slate-500 dark:text-slate-400">
                                    Data yayasan terpadu
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            {/* Layanan Section (5-col navy card + 7-col feature cards) */}
            <section
                id="layanan"
                className="scroll-mt-16 bg-[#FAFBFD] py-18 sm:py-24 dark:bg-[#091224]"
            >
                <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                    <div className="grid gap-6 lg:grid-cols-12">
                        <div className="relative flex flex-col justify-between overflow-hidden rounded-[2rem] bg-gradient-to-br from-[#0F2143] via-[#173468] to-[#2654A0] p-8 text-white shadow-xl lg:col-span-5 lg:p-10">
                            <div
                                aria-hidden="true"
                                className="pointer-events-none absolute -top-20 -right-20 size-64 rounded-full border border-white/10 bg-sky-400/10 blur-2xl"
                            />
                            <div
                                aria-hidden="true"
                                className="pointer-events-none absolute -bottom-16 -left-16 size-52 rounded-full border border-dashed border-sky-200/20"
                            />

                            <div className="relative">
                                <span className="inline-flex items-center gap-2 rounded-full border border-white/15 bg-white/10 px-3.5 py-1 text-xs font-semibold tracking-wide text-sky-100 uppercase backdrop-blur-xs">
                                    <Building2 className="size-3.5 text-[#F4C453]" />
                                    Layanan SIBoard
                                </span>

                                <h2 className="mt-5 text-3xl leading-tight font-bold tracking-tight sm:text-4xl">
                                    Semua Kebutuhan Asrama dalam{' '}
                                    <span className="text-sky-300 italic">
                                        Satu Portal
                                    </span>
                                </h2>

                                <p className="mt-4 text-sm leading-relaxed text-sky-100/85 sm:text-base">
                                    Dirancang untuk mendukung ketertiban
                                    kegiatan harian asrama, mulai dari presensi
                                    kehadiran, perizinan siswa, penataan kamar,
                                    hingga pembinaan karakter di Yayasan Putra
                                    Harapan.
                                </p>
                            </div>

                            <div className="relative mt-10 pt-6">
                                <div className="mb-6 grid grid-cols-2 gap-3 rounded-2xl border border-white/12 bg-white/8 p-4 backdrop-blur-xs">
                                    <div>
                                        <p className="text-xs text-sky-200">
                                            Lingkungan
                                        </p>
                                        <p className="mt-0.5 text-sm font-bold text-white sm:text-base">
                                            Putra Harapan
                                        </p>
                                    </div>
                                    <div>
                                        <p className="text-xs text-sky-200">
                                            Fokus Layanan
                                        </p>
                                        <p className="mt-0.5 text-sm font-bold text-[#F4C453] sm:text-base">
                                            Boarding Terpadu
                                        </p>
                                    </div>
                                </div>

                                <Link
                                    href={tujuanUtama}
                                    className="inline-flex items-center gap-2 rounded-full bg-white px-5.5 py-3 text-sm font-semibold text-[#14274E] shadow-md transition-all hover:-translate-y-0.5 hover:bg-[#EEF4FC] focus-visible:ring-2 focus-visible:ring-white focus-visible:outline-none"
                                >
                                    <span>
                                        {user
                                            ? 'Buka Dasbor'
                                            : 'Mulai Akses Layanan'}
                                    </span>
                                    <ArrowRight className="size-4" />
                                </Link>
                            </div>
                        </div>

                        <div className="grid gap-5 sm:grid-cols-2 lg:col-span-7">
                            {LAYANAN_UTAMA.map((item) => {
                                const Ikon = item.ikon;
                                return (
                                    <div
                                        key={item.judul}
                                        className="group flex flex-col justify-between rounded-[1.5rem] border border-[#DCE7F7] bg-white p-6 transition-all hover:-translate-y-0.5 hover:border-[#25539E]/35 hover:shadow-lg hover:shadow-[#14274E]/5 dark:border-white/10 dark:bg-[#0F1B33] dark:hover:border-sky-400/30 dark:hover:bg-[#132340]"
                                    >
                                        <div>
                                            <div className="flex items-center justify-between">
                                                <div className="flex h-11 w-11 items-center justify-center rounded-2xl bg-[#EEF4FC] transition-colors group-hover:bg-[#DCE7F7] dark:bg-[#173468] dark:group-hover:bg-[#25539E]/40">
                                                    <Ikon className="size-5 text-[#25539E] dark:text-sky-300" />
                                                </div>
                                                <span className="rounded-full bg-[#F8FAFE] px-2.5 py-1 text-[11px] font-semibold text-[#25539E] ring-1 ring-[#DCE7F7] dark:bg-[#101F3A] dark:text-sky-200 dark:ring-white/10">
                                                    {item.label}
                                                </span>
                                            </div>

                                            <h3 className="mt-5 text-lg font-bold text-[#0F2143] dark:text-white">
                                                {item.judul}
                                            </h3>
                                            <p className="mt-2 text-sm leading-relaxed text-slate-600 dark:text-slate-300">
                                                {item.deskripsi}
                                            </p>
                                        </div>
                                    </div>
                                );
                            })}
                        </div>
                    </div>
                </div>
            </section>

            {/* Tentang Section */}
            <section
                id="tentang"
                className="scroll-mt-16 bg-[#F4F8FD] py-18 sm:py-24 dark:bg-[#0B162C]"
            >
                <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                    <div className="mx-auto max-w-2xl text-center">
                        <span className="inline-flex items-center gap-2 rounded-full border border-[#DCE7F7] bg-white px-3.5 py-1 text-xs font-semibold text-[#25539E] dark:border-white/15 dark:bg-[#101F3A] dark:text-sky-300">
                            Tentang SIBoard
                        </span>
                        <h2 className="mt-4 text-3xl font-bold tracking-tight text-[#0F2143] sm:text-4xl dark:text-white">
                            Boarding Terpadu Yayasan Putra Harapan
                        </h2>
                        <p className="mt-3 text-sm leading-relaxed text-slate-600 sm:text-base dark:text-slate-300">
                            Menghadirkan pengelolaan asrama yang rapi, nyaman,
                            dan terhubung dengan ekosistem layanan Yayasan Putra
                            Harapan.
                        </p>
                    </div>

                    <div className="mt-12 grid gap-6 md:grid-cols-3">
                        {KEUNGGULAN.map((item) => {
                            const Ikon = item.ikon;
                            return (
                                <div
                                    key={item.judul}
                                    className="rounded-[1.5rem] border border-[#DCE7F7] bg-white p-7 shadow-xs dark:border-white/10 dark:bg-[#0F1B33]"
                                >
                                    <div className="flex h-12 w-12 items-center justify-center rounded-2xl bg-[#EEF4FC] dark:bg-[#173468]">
                                        <Ikon className="size-6 text-[#25539E] dark:text-sky-300" />
                                    </div>
                                    <h3 className="mt-5 text-lg font-bold text-[#0F2143] dark:text-white">
                                        {item.judul}
                                    </h3>
                                    <p className="mt-2 text-sm leading-relaxed text-slate-600 dark:text-slate-300">
                                        {item.deskripsi}
                                    </p>
                                </div>
                            );
                        })}
                    </div>
                </div>
            </section>

            {/* Cara Mulai Section */}
            <section
                id="cara-mulai"
                className="scroll-mt-16 bg-white py-18 sm:py-24 dark:bg-[#091224]"
            >
                <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                    <div className="mx-auto max-w-2xl text-center">
                        <span className="inline-flex items-center gap-2 rounded-full border border-[#DCE7F7] bg-[#F7FAFE] px-3.5 py-1 text-xs font-semibold text-[#25539E] dark:border-white/15 dark:bg-[#101F3A] dark:text-sky-300">
                            Alur Akses
                        </span>
                        <h2 className="mt-4 text-3xl font-bold tracking-tight text-[#0F2143] sm:text-4xl dark:text-white">
                            Mulai Menggunakan SIBoard dalam 3 Langkah
                        </h2>
                    </div>

                    <div className="mt-12 grid gap-6 md:grid-cols-3">
                        {LANGKAH_MULAI.map((langkah) => (
                            <div
                                key={langkah.nomor}
                                className="relative rounded-[1.5rem] border border-[#DCE7F7] bg-[#F8FAFE] p-7 dark:border-white/10 dark:bg-[#0F1B33]"
                            >
                                <span className="inline-flex h-10 w-10 items-center justify-center rounded-xl bg-[#14274E] text-sm font-bold text-[#F4C453] dark:bg-[#173468]">
                                    {langkah.nomor}
                                </span>
                                <h3 className="mt-5 text-lg font-bold text-[#0F2143] dark:text-white">
                                    {langkah.judul}
                                </h3>
                                <p className="mt-2 text-sm leading-relaxed text-slate-600 dark:text-slate-300">
                                    {langkah.deskripsi}
                                </p>
                            </div>
                        ))}
                    </div>

                    {/* CTA Banner */}
                    <div className="mt-16 overflow-hidden rounded-[2rem] bg-gradient-to-r from-[#0F2143] via-[#173468] to-[#2654A0] p-8 text-white shadow-xl sm:p-12">
                        <div className="flex flex-col items-start justify-between gap-6 lg:flex-row lg:items-center">
                            <div className="max-w-xl">
                                <h2 className="text-2xl font-bold tracking-tight sm:text-3xl">
                                    Siap Mengakses Portal Asrama SIBoard?
                                </h2>
                                <p className="mt-2.5 text-sm leading-relaxed text-sky-100/85 sm:text-base">
                                    Masuk menggunakan akun Master Data yayasan
                                    untuk mengakses layanan presensi, perizinan,
                                    dan informasi asrama.
                                </p>
                            </div>
                            <Link
                                href={tujuanUtama}
                                className="inline-flex shrink-0 items-center gap-2 rounded-full bg-[#F4C453] px-6 py-3.5 text-sm font-bold text-[#0F2143] shadow-md transition-all hover:-translate-y-0.5 hover:bg-[#f6cf6f]"
                            >
                                <span>{labelUtama}</span>
                                <ArrowRight className="size-4" />
                            </Link>
                        </div>
                    </div>
                </div>
            </section>

            {/* Footer (Gaya SIPus: 3 kolom + bar hak cipta & lokasi) */}
            <footer className="border-t border-[#DCE7F7] bg-white pt-14 pb-10 dark:border-white/10 dark:bg-[#08101F]">
                <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                    <div className="grid gap-10 md:grid-cols-12">
                        <div className="md:col-span-5">
                            <div className="flex items-center gap-3">
                                <img
                                    src="/asset/logoyayasan.png"
                                    alt="Logo Yayasan Putra Harapan"
                                    className="h-9 w-9 rounded-lg object-contain"
                                />
                                <div>
                                    <div className="flex items-center gap-2">
                                        <span className="text-base font-bold text-[#0F2143] dark:text-white">
                                            SIBoard
                                        </span>
                                        <span className="rounded-full bg-[#EEF4FC] px-2.5 py-0.5 text-[10px] font-bold tracking-wide text-[#25539E] uppercase dark:bg-[#173468] dark:text-sky-200">
                                            Boarding
                                        </span>
                                    </div>
                                    <p className="text-xs text-slate-500 dark:text-slate-400">
                                        Yayasan Putra Harapan
                                    </p>
                                </div>
                            </div>

                            <p className="mt-4 max-w-sm text-sm leading-relaxed text-slate-600 dark:text-slate-300">
                                Sistem Informasi Boarding (SIBoard) melayani
                                pengelolaan presensi, perizinan, hunian kamar,
                                dan pembinaan siswa di asrama Yayasan Putra
                                Harapan.
                            </p>
                        </div>

                        <div className="md:col-span-3">
                            <p className="text-xs font-bold tracking-wider text-[#0F2143] uppercase dark:text-white">
                                Navigasi
                            </p>
                            <ul className="mt-4 space-y-2.5 text-sm text-slate-600 dark:text-slate-300">
                                <li>
                                    <a
                                        href="#tentang"
                                        onClick={(e) => scrollKe(e, 'tentang')}
                                        className="transition-colors hover:text-[#25539E] dark:hover:text-sky-300"
                                    >
                                        Tentang
                                    </a>
                                </li>
                                <li>
                                    <a
                                        href="#layanan"
                                        onClick={(e) => scrollKe(e, 'layanan')}
                                        className="transition-colors hover:text-[#25539E] dark:hover:text-sky-300"
                                    >
                                        Layanan
                                    </a>
                                </li>
                                <li>
                                    <a
                                        href="#cara-mulai"
                                        onClick={(e) =>
                                            scrollKe(e, 'cara-mulai')
                                        }
                                        className="transition-colors hover:text-[#25539E] dark:hover:text-sky-300"
                                    >
                                        Cara mulai
                                    </a>
                                </li>
                            </ul>
                        </div>

                        <div className="md:col-span-4">
                            <p className="text-xs font-bold tracking-wider text-[#0F2143] uppercase dark:text-white">
                                Layanan Boarding
                            </p>
                            <ul className="mt-4 space-y-2.5 text-sm text-slate-600 dark:text-slate-300">
                                <li>
                                    <strong className="font-semibold text-[#0F2143] dark:text-white">
                                        Presensi
                                    </strong>{' '}
                                    — Kehadiran terjadwal & geofence
                                </li>
                                <li>
                                    <strong className="font-semibold text-[#0F2143] dark:text-white">
                                        Perizinan
                                    </strong>{' '}
                                    — Izin keluar & dispensasi
                                </li>
                                <li>
                                    <strong className="font-semibold text-[#0F2143] dark:text-white">
                                        Hunian
                                    </strong>{' '}
                                    — Penataan kamar & penghuni
                                </li>
                                <li>
                                    <strong className="font-semibold text-[#0F2143] dark:text-white">
                                        Pembinaan
                                    </strong>{' '}
                                    — Kesehatan, kunjungan & karakter
                                </li>
                            </ul>
                        </div>
                    </div>

                    <div className="mt-12 flex flex-col items-center justify-between gap-2 border-t border-[#DCE7F7] pt-6 text-xs text-slate-500 sm:flex-row dark:border-white/10 dark:text-slate-400">
                        <p>
                            © {TAHUN_SEKARANG} Yayasan Putra Harapan. SIBoard —
                            Sistem Informasi Boarding.
                        </p>
                        <p>Purwokerto Barat, Banyumas</p>
                    </div>
                </div>
            </footer>
        </div>
    );
}
