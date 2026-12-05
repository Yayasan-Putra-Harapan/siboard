import {
    AlarmClock,
    ArrowRight,
    BedDouble,
    ClipboardList,
    DoorOpen,
    HeartPulse,
    MapPin,
    MapPinCheckInside,
    Pin,
    ShieldAlert,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { Head, Link } from '@inertiajs/react';
import Kosong from '@/Components/kosong';
import PageHeader from '@/Components/page-header';
import StatusBadge from '@/Components/status-badge';
import { Button } from '@/Components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/Components/ui/card';
import BadgeKehadiran from '@/Components/presensi/badge-kehadiran';
import { useAkun } from '@/hooks/use-auth';
import { formatJam, formatWaktu } from '@/lib/format';
import { rute } from '@/lib/rute';
import type { KartuSesi, KeadaanSesi, Kehadiran, RingkasSiswa } from '@/types';

type Pengumuman = {
    id: number;
    judul: string;
    isi: string;
    disematkan: boolean;
    terbit_at: string | null;
    penulis: string;
};

type IzinRingkas = {
    id: number;
    siswa: RingkasSiswa;
    jenis_label: string;
    status: string;
    status_label: string;
    mulai: string;
    rencana_kembali: string;
    terlambat: boolean;
};

/** Satu sesi pada jadwal semua sesi hari ini (JadwalSesi::sajikan), tanpa status pribadi. */
type JadwalSesi = {
    id: number;
    nama: string;
    jam_mulai: string;
    jam_selesai: string;
    batas_tepat_waktu: string | null;
    peruntukan: 'L' | 'P' | null;
    lokasi: string[];
    keadaan: KeadaanSesi;
    keadaan_label: string;
    status?: undefined;
    status_label?: undefined;
    presensi?: undefined;
    bisa_presensi?: undefined;
};

type Dasbor = {
    pengumuman: Pengumuman[];
    presensi: {
        tanggal: string;
        /** Sesi wajib saya hari ini + status; null = akun tanpa kategori presensi. */
        saya: KartuSesi[] | null;
        /** Semua sesi hari ini; hanya untuk admin & pengelola. */
        semua: JadwalSesi[] | null;
    };
    petugas: {
        hunian: { kapasitas: number; terisi: number; kamar: number };
        izin: { menunggu: number; sedangKeluar: number; terlambat: number };
        pelanggaran_minggu_ini: number;
        kesehatan_aktif: number;
        kunjungan_hari_ini: number;
        izin_menunggu: IzinRingkas[];
        terlambat_kembali: IzinRingkas[];
        presensi_siswa: {
            id: number;
            nama: string;
            jam: string;
            keadaan: KeadaanSesi;
            keadaan_label: string;
            jumlah: Record<Kehadiran, number>;
            total: number;
        }[];
    } | null;
    siswa: {
        id: number;
        kamar: string | null;
        total_poin: number;
        izin_berjalan: IzinRingkas | null;
    } | null;
};

/** Warna ikon kartu angka, sama dengan kartu statistik dasbor Master Data. */
const WARNA = {
    biru: 'bg-blue-50 text-blue-600 dark:bg-blue-950/40 dark:text-blue-400',
    hijau: 'bg-emerald-50 text-emerald-600 dark:bg-emerald-950/40 dark:text-emerald-400',
    ungu: 'bg-purple-50 text-purple-600 dark:bg-purple-950/40 dark:text-purple-400',
    kuning: 'bg-amber-50 text-amber-600 dark:bg-amber-950/40 dark:text-amber-400',
    merah: 'bg-red-50 text-red-600 dark:bg-red-950/40 dark:text-red-400',
    langit: 'bg-sky-50 text-sky-600 dark:bg-sky-950/40 dark:text-sky-400',
} as const;

function KartuAngka({
    judul,
    nilai,
    keterangan,
    ikon: Ikon,
    warna,
    ke,
    sorot = false,
}: {
    judul: string;
    nilai: string | number;
    keterangan?: string;
    ikon: LucideIcon;
    warna: keyof typeof WARNA;
    ke?: string;
    sorot?: boolean;
}) {
    return (
        <Card className={sorot ? 'border-red-300 dark:border-red-900' : ''}>
            <CardHeader className="flex flex-row items-center justify-between gap-2 pb-2">
                <CardTitle className="text-xs font-medium text-muted-foreground">
                    {judul}
                </CardTitle>
                <div className={`rounded-md p-2 ${WARNA[warna]}`}>
                    <Ikon className="h-4 w-4" />
                </div>
            </CardHeader>
            <CardContent>
                <div className="text-2xl font-bold tabular-nums">{nilai}</div>
                <div className="flex items-center justify-between gap-2 pt-2">
                    <p className="text-xs text-muted-foreground">
                        {keterangan}
                    </p>
                    {ke && (
                        <Link
                            href={ke}
                            className="inline-flex shrink-0 items-center text-xs font-medium text-primary hover:underline"
                        >
                            Lihat <ArrowRight className="ml-1 h-3 w-3" />
                        </Link>
                    )}
                </div>
            </CardContent>
        </Card>
    );
}

function JudulSeksi({ children }: { children: string }) {
    return (
        <h3 className="mb-3 text-xs font-semibold tracking-wider text-muted-foreground uppercase">
            {children}
        </h3>
    );
}

function DaftarIzin({
    judul,
    data,
    kosong,
    terlambat = false,
}: {
    judul: string;
    data: IzinRingkas[];
    kosong: string;
    terlambat?: boolean;
}) {
    return (
        <Card>
            <CardHeader>
                <CardTitle className="text-base">{judul}</CardTitle>
            </CardHeader>
            <CardContent>
                {data.length === 0 ? (
                    <p className="text-sm text-muted-foreground">{kosong}</p>
                ) : (
                    <ul className="divide-y text-sm">
                        {data.map((i) => (
                            <li
                                key={i.id}
                                className="flex items-start justify-between gap-3 py-2"
                            >
                                <div className="min-w-0">
                                    <Link
                                        href={rute.profilSiswa(i.siswa.id)}
                                        className="font-medium hover:underline"
                                    >
                                        {i.siswa.name}
                                    </Link>
                                    <p className="truncate text-xs text-muted-foreground">
                                        {i.jenis_label} ·{' '}
                                        {i.siswa.kamar ?? 'belum ada kamar'}
                                    </p>
                                </div>
                                <div className="shrink-0 text-right text-xs text-muted-foreground">
                                    {terlambat ? 'Seharusnya kembali' : 'Mulai'}
                                    <div
                                        className={
                                            terlambat
                                                ? 'font-medium text-red-600 dark:text-red-400'
                                                : 'font-medium text-foreground'
                                        }
                                    >
                                        {formatWaktu(
                                            terlambat
                                                ? i.rencana_kembali
                                                : i.mulai,
                                        )}
                                    </div>
                                </div>
                            </li>
                        ))}
                    </ul>
                )}
            </CardContent>
        </Card>
    );
}

const NADA_KEADAAN = {
    dibuka: 'sukses',
    belum_dibuka: 'info',
    ditutup: 'netral',
} as const;

const PERUNTUKAN = { L: 'Putra', P: 'Putri' } as const;

const jam = (j: string | null) => (j ? j.replace(':', '.') : '');

function KartuJadwalPresensi({
    judul,
    deskripsi,
    data,
    kosong,
    aksi,
}: {
    judul: string;
    deskripsi: string;
    data: (JadwalSesi | KartuSesi)[];
    kosong: string;
    aksi?: { label: string; href: string };
}) {
    return (
        <Card>
            <CardHeader className="flex flex-row items-start justify-between gap-3">
                <div className="space-y-1.5">
                    <CardTitle className="text-base">{judul}</CardTitle>
                    <CardDescription>{deskripsi}</CardDescription>
                </div>
                {aksi && (
                    <Button asChild size="sm" variant="outline">
                        <Link href={aksi.href}>{aksi.label}</Link>
                    </Button>
                )}
            </CardHeader>
            <CardContent>
                {data.length === 0 ? (
                    <p className="text-sm text-muted-foreground">{kosong}</p>
                ) : (
                    <ul className="divide-y text-sm">
                        {data.map((s) => (
                            <li
                                key={s.id}
                                className="flex items-start justify-between gap-3 py-2"
                            >
                                <div className="min-w-0">
                                    <div className="font-medium">
                                        {s.nama}
                                        {s.peruntukan && (
                                            <span className="font-normal text-muted-foreground">
                                                {' '}
                                                · {PERUNTUKAN[s.peruntukan]}
                                            </span>
                                        )}
                                    </div>
                                    <p className="text-xs text-muted-foreground tabular-nums">
                                        {jam(s.jam_mulai)}–{jam(s.jam_selesai)}
                                        {s.batas_tepat_waktu &&
                                            ` · tepat waktu s.d. ${jam(s.batas_tepat_waktu)}`}
                                    </p>
                                    {s.lokasi.length > 0 && (
                                        <p className="flex items-center gap-1 truncate text-xs text-muted-foreground">
                                            <MapPin className="size-3 shrink-0" />
                                            {s.lokasi.join(', ')}
                                        </p>
                                    )}
                                </div>
                                <div className="flex shrink-0 flex-col items-end gap-1.5">
                                    {s.status && s.status !== 'belum' ? (
                                        <BadgeKehadiran
                                            status={s.status}
                                            label={
                                                s.presensi
                                                    ? `${s.status_label} ${formatJam(s.presensi.waktu)}`
                                                    : (s.status_label ?? '')
                                            }
                                        />
                                    ) : (
                                        <StatusBadge
                                            status={s.keadaan}
                                            label={s.keadaan_label}
                                            nada={NADA_KEADAAN[s.keadaan]}
                                        />
                                    )}
                                    {s.bisa_presensi && (
                                        <Button asChild size="sm">
                                            <Link href={rute.presensi}>
                                                <MapPinCheckInside /> Presensi
                                            </Link>
                                        </Button>
                                    )}
                                </div>
                            </li>
                        ))}
                    </ul>
                )}
            </CardContent>
        </Card>
    );
}

export default function Dashboard({ dasbor }: { dasbor: Dasbor }) {
    const user = useAkun();
    const { pengumuman, petugas, siswa, presensi } = dasbor;
    const adaPresensi = presensi.saya !== null || presensi.semua !== null;
    const persenHunian =
        petugas && petugas.hunian.kapasitas > 0
            ? Math.round(
                  (petugas.hunian.terisi / petugas.hunian.kapasitas) * 100,
              )
            : 0;

    return (
        <div className="flex flex-1 flex-col gap-6">
            <Head title="Dasbor" />
            <PageHeader
                title={`Assalamu'alaikum, ${user.name}`}
                description={user.role_label}
            />

            {petugas && (
                <>
                    <div>
                        <JudulSeksi>Ringkasan Asrama</JudulSeksi>
                        <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                            <KartuAngka
                                judul="Hunian asrama"
                                nilai={`${petugas.hunian.terisi}/${petugas.hunian.kapasitas}`}
                                keterangan={`${persenHunian}% terisi · ${petugas.hunian.kamar} kamar aktif`}
                                ikon={BedDouble}
                                warna="biru"
                                ke={rute.kamar}
                            />
                            <KartuAngka
                                judul="Izin menunggu persetujuan"
                                nilai={petugas.izin.menunggu}
                                keterangan={`${petugas.izin.sedangKeluar} siswa sedang di luar asrama`}
                                ikon={DoorOpen}
                                warna="kuning"
                                ke={`${rute.izin}?tab=menunggu`}
                            />
                            <KartuAngka
                                judul="Terlambat kembali"
                                nilai={petugas.izin.terlambat}
                                keterangan="Melewati rencana waktu kembali"
                                ikon={AlarmClock}
                                warna="merah"
                                ke={`${rute.izin}?tab=terlambat`}
                                sorot={petugas.izin.terlambat > 0}
                            />
                            <KartuAngka
                                judul="Pelanggaran pekan ini"
                                nilai={petugas.pelanggaran_minggu_ini}
                                ikon={ShieldAlert}
                                warna="ungu"
                                ke={rute.pelanggaran}
                            />
                            <KartuAngka
                                judul="Siswa dalam perawatan"
                                nilai={petugas.kesehatan_aktif}
                                keterangan="Status belum sembuh"
                                ikon={HeartPulse}
                                warna="hijau"
                                ke={rute.kesehatan}
                            />
                            <KartuAngka
                                judul="Kunjungan hari ini"
                                nilai={petugas.kunjungan_hari_ini}
                                ikon={ClipboardList}
                                warna="langit"
                                ke={rute.kunjungan}
                            />
                        </div>
                    </div>

                    {petugas.presensi_siswa.length > 0 && (
                        <Card>
                            <CardHeader className="flex flex-row items-start justify-between gap-3">
                                <div className="space-y-1.5">
                                    <CardTitle className="text-base">
                                        Presensi siswa hari ini
                                    </CardTitle>
                                    <CardDescription>
                                        Siswa binaan yang wajib di tiap sesi.
                                    </CardDescription>
                                </div>
                                <Button asChild size="sm" variant="outline">
                                    <Link href={rute.pantauPresensi}>
                                        Pantau
                                    </Link>
                                </Button>
                            </CardHeader>
                            <CardContent>
                                <ul className="divide-y text-sm">
                                    {petugas.presensi_siswa.map((s) => {
                                        const j = s.jumlah;
                                        const hadir =
                                            j.tepat_waktu +
                                            j.terlambat +
                                            j.hadir;
                                        return (
                                            <li key={s.id}>
                                                <Link
                                                    href={`${rute.pantauPresensi}?sesi=${s.id}`}
                                                    className="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 py-2 hover:bg-muted/40"
                                                >
                                                    <span className="min-w-40">
                                                        <span className="font-medium">
                                                            {s.nama}
                                                        </span>{' '}
                                                        <span className="text-xs text-muted-foreground tabular-nums">
                                                            {s.jam}
                                                        </span>
                                                    </span>
                                                    <span className="flex flex-wrap items-center gap-x-3 text-xs tabular-nums">
                                                        <span>
                                                            <b>{hadir}</b>/
                                                            {s.total} hadir
                                                        </span>
                                                        <span className="text-muted-foreground">
                                                            izin/sakit{' '}
                                                            {j.izin + j.sakit}
                                                        </span>
                                                        {j.belum > 0 && (
                                                            <span className="text-muted-foreground">
                                                                belum {j.belum}
                                                            </span>
                                                        )}
                                                        {j.alpa > 0 && (
                                                            <span className="font-semibold text-red-600 dark:text-red-400">
                                                                alpa {j.alpa}
                                                            </span>
                                                        )}
                                                        <StatusBadge
                                                            status={s.keadaan}
                                                            label={
                                                                s.keadaan_label
                                                            }
                                                            nada={
                                                                NADA_KEADAAN[
                                                                    s.keadaan
                                                                ]
                                                            }
                                                        />
                                                    </span>
                                                </Link>
                                            </li>
                                        );
                                    })}
                                </ul>
                            </CardContent>
                        </Card>
                    )}

                    <div className="grid gap-4 lg:grid-cols-2">
                        <DaftarIzin
                            judul="Izin menunggu persetujuan"
                            data={petugas.izin_menunggu}
                            kosong="Tidak ada pengajuan izin baru."
                        />
                        <DaftarIzin
                            judul="Belum kembali tepat waktu"
                            data={petugas.terlambat_kembali}
                            kosong="Semua siswa yang izin sudah kembali tepat waktu."
                            terlambat
                        />
                    </div>
                </>
            )}

            {siswa && (
                <div>
                    <JudulSeksi>Status Saya</JudulSeksi>
                    <div className="grid gap-4 sm:grid-cols-3">
                        <KartuAngka
                            judul="Kamar"
                            nilai={siswa.kamar ?? 'Belum ditempatkan'}
                            ikon={BedDouble}
                            warna="biru"
                            ke={rute.profilSiswa(siswa.id)}
                        />
                        <KartuAngka
                            judul="Total poin pelanggaran"
                            nilai={siswa.total_poin}
                            ikon={ShieldAlert}
                            warna="ungu"
                            ke={rute.profilSiswa(siswa.id)}
                        />
                        <Card>
                            <CardHeader className="pb-2">
                                <CardTitle className="text-xs font-medium text-muted-foreground">
                                    Izin berjalan
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-2">
                                {siswa.izin_berjalan ? (
                                    <>
                                        <div className="flex flex-wrap items-center gap-2">
                                            <span className="font-medium">
                                                {
                                                    siswa.izin_berjalan
                                                        .jenis_label
                                                }
                                            </span>
                                            <StatusBadge
                                                status={
                                                    siswa.izin_berjalan.status
                                                }
                                                label={
                                                    siswa.izin_berjalan
                                                        .status_label
                                                }
                                            />
                                            {siswa.izin_berjalan.terlambat && (
                                                <StatusBadge
                                                    status="terlambat"
                                                    nada="bahaya"
                                                    label="Terlambat"
                                                />
                                            )}
                                        </div>
                                        <p className="text-xs text-muted-foreground">
                                            Kembali paling lambat{' '}
                                            {formatWaktu(
                                                siswa.izin_berjalan
                                                    .rencana_kembali,
                                            )}
                                        </p>
                                    </>
                                ) : (
                                    <p className="text-sm text-muted-foreground">
                                        Tidak ada izin berjalan.
                                    </p>
                                )}
                                <Button asChild size="sm" variant="outline">
                                    <Link href={rute.izin}>
                                        Ajukan / lihat izin
                                    </Link>
                                </Button>
                            </CardContent>
                        </Card>
                    </div>
                </div>
            )}

            {adaPresensi && (
                <section>
                    <JudulSeksi>Presensi Hari Ini</JudulSeksi>
                    <div className="grid gap-4 lg:grid-cols-2">
                        {presensi.saya !== null && (
                            <KartuJadwalPresensi
                                judul="Jadwal presensi saya"
                                deskripsi="Presensi GPS hanya bisa dilakukan saat sesi sedang dibuka."
                                data={presensi.saya}
                                aksi={{
                                    label: 'Buka presensi',
                                    href: rute.presensi,
                                }}
                                kosong={
                                    siswa && siswa.kamar === null
                                        ? 'Belum ada jadwal: kamu belum ditempatkan di kamar asrama.'
                                        : 'Tidak ada sesi presensi hari ini.'
                                }
                            />
                        )}
                        {presensi.semua !== null && (
                            <KartuJadwalPresensi
                                judul="Sesi presensi hari ini"
                                deskripsi="Semua sesi aktif yang berlaku hari ini."
                                data={presensi.semua}
                                kosong="Belum ada sesi aktif untuk hari ini."
                                aksi={{
                                    label: 'Atur sesi',
                                    href: rute.sesiPresensi,
                                }}
                            />
                        )}
                    </div>
                </section>
            )}

            <section>
                <JudulSeksi>Pengumuman</JudulSeksi>
                {pengumuman.length === 0 ? (
                    <Kosong>Belum ada pengumuman.</Kosong>
                ) : (
                    <div className="grid gap-3 lg:grid-cols-2">
                        {pengumuman.map((p) => (
                            <Card key={p.id}>
                                <CardHeader className="pb-2">
                                    <CardTitle className="flex items-center gap-2 text-base">
                                        {p.disematkan && (
                                            <Pin className="size-4 text-amber-600" />
                                        )}
                                        {p.judul}
                                    </CardTitle>
                                    <CardDescription>
                                        {p.penulis} · {formatWaktu(p.terbit_at)}
                                    </CardDescription>
                                </CardHeader>
                                <CardContent>
                                    <p className="text-sm whitespace-pre-line">
                                        {p.isi}
                                    </p>
                                </CardContent>
                            </Card>
                        ))}
                    </div>
                )}
            </section>
        </div>
    );
}
