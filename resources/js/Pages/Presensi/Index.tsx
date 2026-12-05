import { Head, router, usePoll } from '@inertiajs/react';
import {
    AlertTriangle,
    CheckCircle2,
    ChevronLeft,
    ChevronRight,
    Clock,
    Info,
    LocateFixed,
    MapPin,
    MapPinCheckInside,
    RefreshCw,
    XCircle,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import type { ReactNode } from 'react';
import FormField from '@/Components/form-field';
import InputBukti from '@/Components/izin/input-bukti';
import Kosong from '@/Components/kosong';
import PageHeader from '@/Components/page-header';
import BadgeKehadiran from '@/Components/presensi/badge-kehadiran';
import PetaPresensi from '@/Components/presensi/peta-presensi';
import StatusBadge from '@/Components/status-badge';
import { Alert, AlertDescription, AlertTitle } from '@/Components/ui/alert';
import { Button } from '@/Components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardFooter,
    CardHeader,
    CardTitle,
} from '@/Components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/Components/ui/dialog';
import { Input } from '@/Components/ui/input';
import { Spinner } from '@/Components/ui/spinner';
import { Textarea } from '@/Components/ui/textarea';
import { ToggleGroup, ToggleGroupItem } from '@/Components/ui/toggle-group';
import { useForm } from '@/hooks/use-form';
import { useLokasi } from '@/hooks/use-lokasi';
import { endpoint } from '@/lib/endpoint';
import { formatJam, sekarang as sekarangLokal } from '@/lib/format';
import { formatJarak, jarakKePoligon, titikDalamPoligon } from '@/lib/geo';
import type { TitikTengah } from '@/lib/peta';
import { rute } from '@/lib/rute';
import { cn } from '@/lib/utils';
import type { KartuSesi, Kehadiran, RiwayatPresensi } from '@/types';

type Props = {
    sesi: KartuSesi[];
    sekarang: { iso: string; label: string };
    riwayat: RiwayatPresensi;
    peta: TitikTengah;
    akurasiMaks: number | null;
    bisaIzin: boolean;
    belumDitempatkan: boolean;
    /** Keterangan hari libur presensi hari ini (null = bukan libur). */
    libur: string | null;
};

const PERUNTUKAN = { L: 'Putra', P: 'Putri' } as const;

/** "06:30" → "06.30" */
const jam = (j: string | null) => (j ? j.replace(':', '.') : '');

/* ------------------------------------------------------------------ kartu sesi */

function Kotak({
    nada,
    ikon,
    children,
}: {
    nada: 'sukses' | 'info' | 'peringatan' | 'bahaya' | 'netral';
    ikon: ReactNode;
    children: ReactNode;
}) {
    const kelas = {
        sukses: 'border-emerald-200 bg-emerald-50 text-emerald-900 dark:border-emerald-900 dark:bg-emerald-950/50 dark:text-emerald-100',
        info: 'border-sky-200 bg-sky-50 text-sky-900 dark:border-sky-900 dark:bg-sky-950/50 dark:text-sky-100',
        peringatan:
            'border-amber-200 bg-amber-50 text-amber-900 dark:border-amber-900 dark:bg-amber-950/50 dark:text-amber-100',
        bahaya: 'border-red-200 bg-red-50 text-red-900 dark:border-red-900 dark:bg-red-950/50 dark:text-red-100',
        netral: 'border-border bg-muted/50 text-muted-foreground',
    }[nada];

    return (
        <div
            className={cn(
                'flex items-start gap-2 rounded-md border px-3 py-2 text-sm [&_svg]:mt-0.5 [&_svg]:size-4 [&_svg]:shrink-0',
                kelas,
            )}
        >
            {ikon}
            <div className="min-w-0">{children}</div>
        </div>
    );
}

function Keterangan({ s }: { s: KartuSesi }) {
    if (s.presensi) {
        return (
            <Kotak nada="sukses" ikon={<CheckCircle2 />}>
                Tercatat pukul {formatJam(s.presensi.waktu)} ·{' '}
                {s.presensi.status_label}
                {s.presensi.gedung && ` · ${s.presensi.gedung}`}
            </Kotak>
        );
    }
    if ((s.status === 'izin' || s.status === 'sakit') && s.izin) {
        return (
            <Kotak nada="info" ikon={<Info />}>
                {s.izin.jenis_label} {s.izin.status_label.toLowerCase()}, jadi
                kamu tidak wajib presensi sesi ini.
                {s.bisa_presensi &&
                    ' Kalau ternyata bisa hadir, tetap boleh presensi.'}
            </Kotak>
        );
    }
    if (s.status === 'alpa') {
        return (
            <Kotak nada="bahaya" ikon={<XCircle />}>
                Tidak ada presensi.{' '}
                {s.menunggu_izin && s.izin
                    ? `${s.izin.jenis_label} masih menunggu persetujuan; status berubah otomatis bila disetujui.`
                    : 'Bila ada kendala (HP rusak, GPS gagal), lapor ke musyrif/atasan.'}
            </Kotak>
        );
    }
    if (s.menunggu_izin && s.izin) {
        return (
            <Kotak nada="peringatan" ikon={<Clock />}>
                {s.izin.jenis_label} menunggu persetujuan musyrif. Sampai
                disetujui, sesi ini tetap wajib.
            </Kotak>
        );
    }
    if (s.area.length === 0) {
        return (
            <Kotak nada="peringatan" ikon={<AlertTriangle />}>
                Area presensi sesi ini belum diatur. Hubungi admin asrama.
            </Kotak>
        );
    }
    if (s.keadaan === 'belum_dibuka') {
        return (
            <Kotak nada="netral" ikon={<Clock />}>
                Presensi dibuka pukul {jam(s.jam_mulai)}.
            </Kotak>
        );
    }

    return (
        <Kotak nada="netral" ikon={<MapPin />}>
            Tekan Presensi setelah kamu berada di {s.lokasi.join(' / ')}.
            Ditutup pukul {jam(s.jam_selesai)}.
        </Kotak>
    );
}

function KartuPresensi({
    s,
    bisaIzin,
    onPresensi,
    onIzin,
}: {
    s: KartuSesi;
    bisaIzin: boolean;
    onPresensi: () => void;
    onIzin: () => void;
}) {
    const badge =
        s.status !== 'belum' ? (
            <BadgeKehadiran status={s.status} label={s.status_label} />
        ) : (
            <StatusBadge
                status={s.keadaan}
                label={s.keadaan_label}
                nada={s.keadaan === 'dibuka' ? 'sukses' : 'info'}
            />
        );
    const tombolIzin = bisaIzin && s.bisa_izin;
    const menunggu = s.keadaan === 'belum_dibuka' && !s.presensi;

    return (
        <Card
            className={cn(
                s.bisa_presensi &&
                    'border-emerald-300 ring-1 ring-emerald-200 dark:border-emerald-800 dark:ring-emerald-950',
            )}
        >
            <CardHeader className="flex flex-row items-start justify-between gap-3">
                <div className="min-w-0 space-y-1">
                    <CardTitle className="text-base">
                        {s.nama}
                        {s.peruntukan && (
                            <span className="font-normal text-muted-foreground">
                                {' '}
                                · {PERUNTUKAN[s.peruntukan]}
                            </span>
                        )}
                    </CardTitle>
                    <CardDescription className="tabular-nums">
                        {jam(s.jam_mulai)}–{jam(s.jam_selesai)}
                        {s.batas_tepat_waktu &&
                            ` · tepat waktu s.d. ${jam(s.batas_tepat_waktu)}`}
                    </CardDescription>
                </div>
                {badge}
            </CardHeader>
            <CardContent className="space-y-3">
                {s.lokasi.length > 0 && (
                    <p className="flex items-center gap-1.5 text-xs text-muted-foreground">
                        <MapPin className="size-3.5 shrink-0" />
                        {s.lokasi.join(', ')}
                    </p>
                )}
                <Keterangan s={s} />
            </CardContent>
            {(s.bisa_presensi || menunggu || tombolIzin) && (
                <CardFooter className="flex flex-wrap gap-2">
                    {s.bisa_presensi && (
                        <Button
                            onClick={onPresensi}
                            className="flex-1 sm:flex-none"
                        >
                            <MapPinCheckInside /> Presensi
                        </Button>
                    )}
                    {menunggu && (
                        <Button variant="outline" disabled>
                            <Clock /> Dibuka {jam(s.jam_mulai)}
                        </Button>
                    )}
                    {tombolIzin && (
                        <Button variant="ghost" onClick={onIzin}>
                            Tidak bisa hadir?
                        </Button>
                    )}
                </CardFooter>
            )}
        </Card>
    );
}

/* ------------------------------------------------------------------ dialog presensi GPS */

function warnaAkurasi(akurasi: number) {
    if (akurasi <= 20) return 'text-emerald-600 dark:text-emerald-400';
    if (akurasi <= 50) return 'text-amber-600 dark:text-amber-400';
    return 'text-red-600 dark:text-red-400';
}

function DialogPresensi({
    sesi,
    peta,
    akurasiMaks,
    onClose,
}: {
    sesi: KartuSesi;
    peta: TitikTengah;
    akurasiMaks: number | null;
    onClose: () => void;
}) {
    const { keadaan, ambil } = useLokasi();
    const form = useForm({ sesi_presensi_id: sesi.id });

    useEffect(() => {
        ambil();
    }, [ambil]);

    const lokasi = keadaan.jenis === 'siap' ? keadaan.lokasi : null;
    const areaDalam = lokasi
        ? sesi.area.find((a) =>
              titikDalamPoligon(lokasi.lat, lokasi.lng, a.poligon),
          )
        : undefined;
    const jarak =
        lokasi && !areaDalam
            ? Math.min(
                  ...sesi.area.map((a) =>
                      jarakKePoligon(lokasi.lat, lokasi.lng, a.poligon),
                  ),
              )
            : null;
    const akurasiTerlaluBesar =
        lokasi !== null && akurasiMaks !== null && lokasi.akurasi > akurasiMaks;

    const kirim = () => {
        if (!lokasi) return;
        form.transform(() => ({
            sesi_presensi_id: sesi.id,
            latitude: lokasi.lat,
            longitude: lokasi.lng,
            akurasi: lokasi.akurasi,
            waktu_perangkat: new Date(lokasi.waktu).toISOString(),
        }));
        form.submit(endpoint.presensi.store(), { onSuccess: onClose });
    };

    return (
        <DialogContent className="max-h-[95vh] overflow-y-auto sm:max-w-2xl">
            <DialogHeader>
                <DialogTitle>Presensi {sesi.nama}</DialogTitle>
                <DialogDescription>
                    Pastikan kamu sudah berada di {sesi.lokasi.join(' / ')}.
                    Waktu presensi dicatat dari jam server.
                </DialogDescription>
            </DialogHeader>

            <div className="h-72 overflow-hidden rounded-md border sm:h-80">
                <PetaPresensi
                    area={sesi.area}
                    lokasi={lokasi}
                    areaDalamId={areaDalam?.id}
                    tengah={peta}
                />
            </div>

            {keadaan.jenis === 'mencari' && (
                <p className="flex items-center gap-2 text-sm text-muted-foreground">
                    <Spinner /> Mengambil lokasi GPS… Tetap di tempat terbuka.
                </p>
            )}

            {keadaan.jenis === 'galat' && (
                <Alert variant="destructive">
                    <AlertTriangle />
                    <AlertTitle>{keadaan.pesan}</AlertTitle>
                    {keadaan.panduan && (
                        <AlertDescription>{keadaan.panduan}</AlertDescription>
                    )}
                </Alert>
            )}

            {lokasi && (
                <div className="space-y-2 text-sm">
                    <p className="flex flex-wrap items-center gap-x-3 gap-y-1">
                        <span className="flex items-center gap-1.5">
                            <LocateFixed className="size-4 text-muted-foreground" />
                            Akurasi{' '}
                            <span
                                className={cn(
                                    'font-medium tabular-nums',
                                    warnaAkurasi(lokasi.akurasi),
                                )}
                            >
                                ±{Math.round(lokasi.akurasi)} m
                            </span>
                        </span>
                        <span className="text-xs text-muted-foreground tabular-nums">
                            {lokasi.lat.toFixed(6)}, {lokasi.lng.toFixed(6)}
                        </span>
                    </p>
                    {areaDalam ? (
                        <Kotak nada="sukses" ikon={<CheckCircle2 />}>
                            Posisi terdeteksi di dalam area {areaDalam.nama}.
                        </Kotak>
                    ) : (
                        <Kotak nada="peringatan" ikon={<AlertTriangle />}>
                            Posisi terdeteksi di luar area
                            {jarak !== null && Number.isFinite(jarak)
                                ? ` (sekitar ${formatJarak(jarak)} dari batas)`
                                : ''}
                            . Dekati lokasi lalu ambil ulang. Kamu tetap bisa
                            mengirim; server yang memutuskan.
                        </Kotak>
                    )}
                    {akurasiTerlaluBesar && (
                        <Kotak nada="peringatan" ikon={<AlertTriangle />}>
                            Akurasi melebihi batas ±{akurasiMaks} m, kemungkinan
                            ditolak. Pindah ke area terbuka lalu ambil ulang.
                        </Kotak>
                    )}
                </div>
            )}

            <DialogFooter className="gap-2">
                <Button
                    type="button"
                    variant="outline"
                    onClick={ambil}
                    disabled={keadaan.jenis === 'mencari' || form.processing}
                >
                    <RefreshCw /> Ambil ulang lokasi
                </Button>
                <Button
                    type="button"
                    onClick={kirim}
                    disabled={!lokasi || form.processing}
                >
                    {form.processing ? <Spinner /> : <MapPinCheckInside />}{' '}
                    Kirim presensi
                </Button>
            </DialogFooter>
        </DialogContent>
    );
}

/* ------------------------------------------------------------------ dialog "tidak bisa hadir" */

const JENIS_IZIN = [
    {
        value: 'sakit',
        label: 'Sakit',
        keterangan:
            'Tidak bisa ikut karena sakit. Berlaku setelah disetujui musyrif.',
    },
    {
        value: 'keluar',
        label: 'Izin keluar',
        keterangan:
            'Keluar asrama sebentar (mis. ke dokter). Berlaku sejak musyrif mencatat kamu keluar.',
    },
    {
        value: 'pulang',
        label: 'Izin pulang',
        keterangan:
            'Pulang ke rumah. Berlaku sejak musyrif mencatat kamu keluar.',
    },
] as const;

function DialogTidakHadir({
    sesi,
    tanggal,
    onClose,
}: {
    sesi: KartuSesi;
    tanggal: string;
    onClose: () => void;
}) {
    // Mulai = awal sesi (atau sekarang bila sesi sudah dibuka), kembali = akhir sesi.
    const awalSesi = `${tanggal}T${sesi.jam_mulai}`;
    const kini = sekarangLokal();
    const form = useForm({
        jenis: 'sakit' as (typeof JENIS_IZIN)[number]['value'],
        alasan: '',
        tujuan: '',
        penjemput: '',
        bukti: null as File | null,
        mulai: awalSesi > kini ? awalSesi : kini,
        rencana_kembali: `${tanggal}T${sesi.jam_selesai}`,
    });
    const terpilih = JENIS_IZIN.find((j) => j.value === form.data.jenis);

    return (
        <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-xl">
            <DialogHeader>
                <DialogTitle>Tidak bisa hadir di {sesi.nama}?</DialogTitle>
                <DialogDescription>
                    Ajukan izin. Musyrif akan memeriksa dan menyetujuinya. Izin
                    berlaku untuk semua sesi di rentang waktunya.
                </DialogDescription>
            </DialogHeader>

            <form
                className="grid gap-4 sm:grid-cols-2"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.submit(endpoint.izin.store(), { onSuccess: onClose });
                }}
            >
                <div className="grid gap-2 sm:col-span-2">
                    <ToggleGroup
                        type="single"
                        variant="outline"
                        aria-label="Jenis izin"
                        className="grid w-full grid-cols-3"
                        value={form.data.jenis}
                        onValueChange={(v) =>
                            v &&
                            form.setData(
                                'jenis',
                                v as (typeof JENIS_IZIN)[number]['value'],
                            )
                        }
                    >
                        {JENIS_IZIN.map((j) => (
                            <ToggleGroupItem
                                key={j.value}
                                value={j.value}
                                className="data-[state=on]:bg-primary data-[state=on]:text-primary-foreground"
                            >
                                {j.label}
                            </ToggleGroupItem>
                        ))}
                    </ToggleGroup>
                    {terpilih && (
                        <p className="text-xs text-muted-foreground">
                            {terpilih.keterangan}
                        </p>
                    )}
                    {form.errors.jenis && (
                        <p className="text-xs font-medium text-destructive">
                            {form.errors.jenis}
                        </p>
                    )}
                </div>

                <FormField
                    label="Alasan"
                    htmlFor="alasan"
                    error={form.errors.alasan}
                    className="sm:col-span-2"
                >
                    <Textarea
                        id="alasan"
                        value={form.data.alasan}
                        placeholder={
                            form.data.jenis === 'sakit'
                                ? 'mis. demam sejak semalam'
                                : 'mis. kontrol ke dokter gigi'
                        }
                        onChange={(e) => form.setData('alasan', e.target.value)}
                        required
                    />
                </FormField>

                <FormField
                    label="Tujuan"
                    htmlFor="tujuan"
                    error={form.errors.tujuan}
                    className={
                        form.data.jenis === 'pulang' ? '' : 'sm:col-span-2'
                    }
                >
                    <Input
                        id="tujuan"
                        required
                        value={form.data.tujuan}
                        placeholder={
                            form.data.jenis === 'sakit'
                                ? 'mis. UKS / klinik'
                                : 'mis. rumah, toko buku'
                        }
                        onChange={(e) => form.setData('tujuan', e.target.value)}
                    />
                </FormField>
                {form.data.jenis === 'pulang' && (
                    <FormField
                        label="Penjemput"
                        htmlFor="penjemput"
                        error={form.errors.penjemput}
                    >
                        <Input
                            id="penjemput"
                            required
                            value={form.data.penjemput}
                            placeholder="mis. Ayah (Bapak Slamet)"
                            onChange={(e) =>
                                form.setData('penjemput', e.target.value)
                            }
                        />
                    </FormField>
                )}

                <FormField
                    label="Mulai"
                    htmlFor="mulai"
                    error={form.errors.mulai}
                >
                    <Input
                        id="mulai"
                        type="datetime-local"
                        value={form.data.mulai}
                        onChange={(e) => form.setData('mulai', e.target.value)}
                        required
                    />
                </FormField>
                <FormField
                    label="Rencana kembali"
                    htmlFor="rencana_kembali"
                    error={form.errors.rencana_kembali}
                >
                    <Input
                        id="rencana_kembali"
                        type="datetime-local"
                        value={form.data.rencana_kembali}
                        onChange={(e) =>
                            form.setData('rencana_kembali', e.target.value)
                        }
                        required
                    />
                </FormField>

                <InputBukti
                    file={form.data.bukti}
                    onChange={(f) => form.setData('bukti', f)}
                    error={form.errors.bukti}
                    className="sm:col-span-2"
                />
                <DialogFooter className="sm:col-span-2">
                    <Button type="button" variant="outline" onClick={onClose}>
                        Batal
                    </Button>
                    <Button type="submit" disabled={form.processing}>
                        {form.processing && <Spinner />} Kirim pengajuan
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    );
}

/* ------------------------------------------------------------------ riwayat */

const URUTAN_RINGKASAN: Kehadiran[] = [
    'tepat_waktu',
    'terlambat',
    'hadir',
    'izin',
    'sakit',
    'alpa',
];

const LABEL_RINGKASAN: Record<Kehadiran, string> = {
    tepat_waktu: 'Tepat waktu',
    terlambat: 'Terlambat',
    hadir: 'Hadir',
    izin: 'Izin',
    sakit: 'Sakit',
    alpa: 'Alpa',
    belum: 'Belum',
};

function Riwayat({ riwayat }: { riwayat: RiwayatPresensi }) {
    const [memuat, setMemuat] = useState(false);
    const { ringkasan } = riwayat;

    const keBulan = (bulan: string) =>
        router.get(
            rute.presensi,
            { bulan },
            {
                only: ['riwayat'],
                preserveState: true,
                preserveScroll: true,
                replace: true,
                onStart: () => setMemuat(true),
                onFinish: () => setMemuat(false),
            },
        );

    return (
        <section className="flex flex-col gap-4 rounded-xl border bg-card p-6 text-card-foreground shadow-xs">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 className="text-base font-semibold">Riwayat</h2>
                    <p className="text-xs text-muted-foreground">
                        Sesi wajib sampai hari ini. Izin & sakit tidak
                        menurunkan persentase.
                    </p>
                </div>
                <div className="flex items-center gap-1">
                    <Button
                        size="icon"
                        variant="outline"
                        aria-label="Bulan sebelumnya"
                        disabled={!riwayat.sebelumnya || memuat}
                        onClick={() =>
                            riwayat.sebelumnya && keBulan(riwayat.sebelumnya)
                        }
                    >
                        <ChevronLeft />
                    </Button>
                    <span className="min-w-32 text-center text-sm font-medium">
                        {memuat ? (
                            <Spinner className="mx-auto" />
                        ) : (
                            riwayat.label
                        )}
                    </span>
                    <Button
                        size="icon"
                        variant="outline"
                        aria-label="Bulan berikutnya"
                        disabled={!riwayat.berikutnya || memuat}
                        onClick={() =>
                            riwayat.berikutnya && keBulan(riwayat.berikutnya)
                        }
                    >
                        <ChevronRight />
                    </Button>
                </div>
            </div>

            <div className="grid gap-3 sm:grid-cols-[auto_1fr] sm:items-center">
                <div className="rounded-lg border px-4 py-3">
                    <div className="text-xs text-muted-foreground">
                        Kehadiran
                    </div>
                    <div className="text-2xl font-bold tabular-nums">
                        {ringkasan.persen === null
                            ? '–'
                            : `${ringkasan.persen.toLocaleString('id-ID')}%`}
                    </div>
                    <div className="text-xs text-muted-foreground tabular-nums">
                        {ringkasan.hadir} hadir dari {ringkasan.wajib} sesi
                    </div>
                </div>
                <div className="flex flex-wrap gap-2">
                    {URUTAN_RINGKASAN.filter(
                        (k) => k !== 'hadir' || ringkasan.jumlah.hadir > 0,
                    ).map((k) => (
                        <BadgeKehadiran
                            key={k}
                            status={k}
                            label={`${LABEL_RINGKASAN[k]} ${ringkasan.jumlah[k]}`}
                            className="px-2.5 py-1 text-sm"
                        />
                    ))}
                </div>
            </div>

            {riwayat.hari.length === 0 ? (
                <Kosong>Belum ada sesi wajib di bulan ini.</Kosong>
            ) : (
                <ul className="divide-y rounded-md border">
                    {riwayat.hari.map((h) => (
                        <li
                            key={h.tanggal}
                            className="flex flex-col gap-2 px-4 py-3 sm:flex-row sm:items-start sm:gap-4"
                        >
                            <div className="w-40 shrink-0 text-sm font-medium">
                                {h.label}
                            </div>
                            <div className="flex flex-wrap gap-2">
                                {h.sesi.map((s) => (
                                    <span
                                        key={s.sesi_id}
                                        className="inline-flex items-center gap-1.5 text-sm"
                                        title={s.jam}
                                    >
                                        <span className="text-muted-foreground">
                                            {s.nama}
                                        </span>
                                        <BadgeKehadiran
                                            status={s.status}
                                            label={
                                                s.waktu
                                                    ? `${s.status_label} ${formatJam(s.waktu)}`
                                                    : s.status_label
                                            }
                                        />
                                    </span>
                                ))}
                            </div>
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}

/* ------------------------------------------------------------------ halaman */

export default function HalamanPresensi({
    sesi,
    sekarang,
    riwayat,
    peta,
    akurasiMaks,
    bisaIzin,
    belumDitempatkan,
    libur,
}: Props) {
    const [presensi, setPresensi] = useState<KartuSesi | null>(null);
    const [izin, setIzin] = useState<KartuSesi | null>(null);
    const tanggal = sekarang.iso.slice(0, 10);

    // Perbarui kartu tiap menit supaya sesi terbuka/tertutup tanpa muat ulang halaman.
    usePoll(60_000, { only: ['sesi', 'sekarang'] });

    const amanUntukGps =
        typeof window === 'undefined' || window.isSecureContext;

    return (
        <div className="flex flex-col gap-6">
            <Head title="Presensi Saya" />
            <div className="flex flex-col gap-4 rounded-xl border bg-card p-6 text-card-foreground shadow-xs">
                <PageHeader
                    title="Presensi Hari Ini"
                    description={
                        <span className="flex items-center gap-1.5">
                            <Clock className="size-3.5" /> Jam server:{' '}
                            {sekarang.label}
                        </span>
                    }
                />

                {!amanUntukGps && (
                    <Alert variant="destructive">
                        <AlertTriangle />
                        <AlertTitle>Presensi harus lewat https://</AlertTitle>
                        <AlertDescription>
                            Browser tidak memberi lokasi GPS pada alamat http.
                            Buka SiBoard lewat alamat https.
                        </AlertDescription>
                    </Alert>
                )}

                {sesi.length === 0 ? (
                    <Kosong>
                        {libur
                            ? `Hari ini libur presensi: ${libur}.`
                            : belumDitempatkan
                              ? 'Kamu belum ditempatkan di kamar asrama, jadi belum ada sesi presensi. Hubungi pengelola asrama.'
                              : 'Tidak ada sesi presensi untukmu hari ini.'}
                    </Kosong>
                ) : (
                    <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                        {sesi.map((s) => (
                            <KartuPresensi
                                key={s.id}
                                s={s}
                                bisaIzin={bisaIzin}
                                onPresensi={() => setPresensi(s)}
                                onIzin={() => setIzin(s)}
                            />
                        ))}
                    </div>
                )}
            </div>

            <Riwayat riwayat={riwayat} />

            <Dialog
                open={presensi !== null}
                onOpenChange={(buka) => !buka && setPresensi(null)}
            >
                {presensi && (
                    <DialogPresensi
                        key={presensi.id}
                        sesi={presensi}
                        peta={peta}
                        akurasiMaks={akurasiMaks}
                        onClose={() => setPresensi(null)}
                    />
                )}
            </Dialog>

            <Dialog
                open={izin !== null}
                onOpenChange={(buka) => !buka && setIzin(null)}
            >
                {izin && (
                    <DialogTidakHadir
                        key={izin.id}
                        sesi={izin}
                        tanggal={tanggal}
                        onClose={() => setIzin(null)}
                    />
                )}
            </Dialog>
        </div>
    );
}
