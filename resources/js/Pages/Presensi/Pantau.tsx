import { Head, Link, router, usePoll } from '@inertiajs/react';
import { CalendarDays, ClipboardCheck, Info, PenLine } from 'lucide-react';
import { useMemo, useState } from 'react';
import FormField from '@/Components/form-field';
import KotakCari from '@/Components/kotak-cari';
import Kosong from '@/Components/kosong';
import PageHeader from '@/Components/page-header';
import BadgeKehadiran from '@/Components/presensi/badge-kehadiran';
import StatusBadge from '@/Components/status-badge';
import { Alert, AlertDescription } from '@/Components/ui/alert';
import { Button } from '@/Components/ui/button';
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
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/Components/ui/table';
import { Textarea } from '@/Components/ui/textarea';
import { ToggleGroup, ToggleGroupItem } from '@/Components/ui/toggle-group';
import { useForm } from '@/hooks/use-form';
import { endpoint } from '@/lib/endpoint';
import { formatJam, formatTanggal, formatWaktu, hariIni } from '@/lib/format';
import { rute } from '@/lib/rute';
import { cn } from '@/lib/utils';
import type { DataPantau, Kehadiran, PesertaPantau } from '@/types';

const SARING: { value: Kehadiran | 'semua'; label: string }[] = [
    { value: 'semua', label: 'Semua' },
    { value: 'belum', label: 'Belum' },
    { value: 'tepat_waktu', label: 'Tepat waktu' },
    { value: 'terlambat', label: 'Terlambat' },
    { value: 'hadir', label: 'Hadir' },
    { value: 'izin', label: 'Izin' },
    { value: 'sakit', label: 'Sakit' },
    { value: 'alpa', label: 'Alpa' },
];

const STATUS_KOREKSI = [
    { value: 'hadir', label: 'Hadir' },
    { value: 'izin', label: 'Izin' },
    { value: 'sakit', label: 'Sakit' },
    { value: 'alpa', label: 'Alpa' },
] as const;

const NADA_KEADAAN = {
    dibuka: 'sukses',
    belum_dibuka: 'info',
    ditutup: 'netral',
} as const;

function Keterangan({ p }: { p: PesertaPantau }) {
    return (
        <div className="space-y-0.5 text-xs text-muted-foreground">
            {p.presensi && (
                <div>
                    GPS {formatJam(p.presensi.waktu)}
                    {p.presensi.gedung && ` · ${p.presensi.gedung}`}
                    {p.presensi.akurasi !== null &&
                        ` · ±${Math.round(p.presensi.akurasi)} m`}
                </div>
            )}
            {p.izin && (
                <div>
                    {p.izin.jenis_label} · {p.izin.status_label}
                    {p.menunggu_izin && ' (belum disetujui)'}
                </div>
            )}
            {p.koreksi && (
                <div className="text-foreground">
                    Koreksi: {p.koreksi.alasan}{' '}
                    <span className="text-muted-foreground">
                        — {p.koreksi.oleh}
                        {p.koreksi.waktu && `, ${formatWaktu(p.koreksi.waktu)}`}
                    </span>
                </div>
            )}
        </div>
    );
}

function DialogKoreksi({
    p,
    pantau,
    onClose,
}: {
    p: PesertaPantau;
    pantau: DataPantau;
    onClose: () => void;
}) {
    const form = useForm({
        user_id: p.user.id,
        sesi_presensi_id: pantau.sesi?.id ?? 0,
        tanggal: pantau.tanggal,
        status: (p.koreksi?.status ?? 'hadir') as string,
        alasan: p.koreksi?.alasan ?? '',
    });
    const hapus = useForm({});

    return (
        <DialogContent className="sm:max-w-lg">
            <DialogHeader>
                <DialogTitle>Koreksi kehadiran {p.user.name}</DialogTitle>
                <DialogDescription>
                    {pantau.sesi?.nama} · {formatTanggal(pantau.tanggal)}.
                    Koreksi mengalahkan presensi GPS & izin, dicatat atas nama
                    Anda, dan tidak ikut deteksi anomali GPS.
                </DialogDescription>
            </DialogHeader>
            <form
                className="grid gap-4"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.submit(endpoint.presensi.koreksi(), {
                        onSuccess: onClose,
                    });
                }}
            >
                <FormField label="Status sebenarnya" error={form.errors.status}>
                    <ToggleGroup
                        type="single"
                        variant="outline"
                        className="grid w-full grid-cols-4 gap-2 data-[variant=outline]:shadow-none"
                        value={form.data.status}
                        onValueChange={(v) => v && form.setData('status', v)}
                    >
                        {STATUS_KOREKSI.map((s) => (
                            <ToggleGroupItem
                                key={s.value}
                                value={s.value}
                                className="h-9 rounded-lg text-muted-foreground/70 first:rounded-l-lg last:rounded-r-lg data-[state=on]:border-foreground data-[state=on]:bg-background data-[state=on]:font-bold data-[state=on]:text-foreground data-[state=on]:ring-1 data-[state=on]:ring-foreground data-[variant=outline]:border-l"
                            >
                                {s.label}
                            </ToggleGroupItem>
                        ))}
                    </ToggleGroup>
                </FormField>
                <FormField
                    label="Alasan"
                    htmlFor="alasan"
                    error={form.errors.alasan}
                >
                    <Textarea
                        id="alasan"
                        required
                        minLength={5}
                        value={form.data.alasan}
                        placeholder="mis. HP disita / baterai habis, hadir di masjid (dicek musyrif)"
                        onChange={(e) => form.setData('alasan', e.target.value)}
                    />
                </FormField>
                <DialogFooter className="gap-2 sm:justify-between">
                    {p.koreksi ? (
                        <Button
                            type="button"
                            variant="ghost"
                            className="text-destructive hover:text-destructive"
                            disabled={hapus.processing}
                            onClick={() =>
                                p.koreksi &&
                                hapus.submit(
                                    endpoint.presensi.hapusKoreksi(
                                        p.koreksi.id,
                                    ),
                                    { onSuccess: onClose },
                                )
                            }
                        >
                            Hapus koreksi
                        </Button>
                    ) : (
                        <span />
                    )}
                    <div className="flex gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={onClose}
                        >
                            Batal
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            {form.processing && <Spinner />} Simpan koreksi
                        </Button>
                    </div>
                </DialogFooter>
            </form>
        </DialogContent>
    );
}

export default function HalamanPantau({ pantau }: { pantau: DataPantau }) {
    const [saring, setSaring] = useState<Kehadiran | 'semua'>('semua');
    const [cari, setCari] = useState('');
    const [koreksi, setKoreksi] = useState<PesertaPantau | null>(null);
    const { sesi, ringkasan } = pantau;

    // Daftar diperbarui tiap 30 detik selama memantau hari ini.
    usePoll(30_000, { only: ['pantau'] }, { autoStart: pantau.hari_ini });

    const buka = (perubahan: { tanggal?: string; sesi?: number }) =>
        router.get(
            rute.pantauPresensi,
            {
                tanggal: perubahan.tanggal ?? pantau.tanggal,
                ...(perubahan.tanggal
                    ? {}
                    : { sesi: perubahan.sesi ?? sesi?.id }),
            },
            { preserveState: true, preserveScroll: true, replace: true },
        );

    const daftar = useMemo(() => {
        const kata = cari.trim().toLowerCase();
        return pantau.peserta.filter(
            (p) =>
                (saring === 'semua' || p.status === saring) &&
                (kata === '' ||
                    p.user.name.toLowerCase().includes(kata) ||
                    (p.user.nomor_induk ?? '').includes(kata) ||
                    (p.user.kamar ?? '').toLowerCase().includes(kata)),
        );
    }, [pantau.peserta, saring, cari]);

    const hadir =
        ringkasan.jumlah.tepat_waktu +
        ringkasan.jumlah.terlambat +
        ringkasan.jumlah.hadir;

    return (
        <>
            <Head title="Pantau Presensi" />
            <div className="flex flex-col gap-4 rounded-xl border bg-card p-6 text-card-foreground shadow-xs">
                <PageHeader
                    title="Pantau Presensi"
                    description={pantau.tanggal_label}
                    actions={
                        <>
                            <div className="relative">
                                <CalendarDays className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                                <Input
                                    type="date"
                                    aria-label="Tanggal"
                                    className="w-44 pl-9"
                                    value={pantau.tanggal}
                                    max={hariIni()}
                                    onChange={(e) =>
                                        e.target.value &&
                                        buka({ tanggal: e.target.value })
                                    }
                                />
                            </div>
                            <Button asChild variant="outline">
                                <Link href={rute.rekapPresensi}>
                                    <ClipboardCheck /> Rekap
                                </Link>
                            </Button>
                        </>
                    }
                />

                {pantau.libur.map((l) => (
                    <Alert key={l.keterangan}>
                        <Info />
                        <AlertDescription>
                            Libur presensi siswa: {l.keterangan}
                        </AlertDescription>
                    </Alert>
                ))}

                {pantau.daftar_sesi.length === 0 ? (
                    <Kosong>Tidak ada sesi presensi pada tanggal ini.</Kosong>
                ) : (
                    <>
                        <ToggleGroup
                            type="single"
                            variant="outline"
                            className="flex w-full flex-wrap justify-start gap-2 data-[variant=outline]:shadow-none"
                            value={String(sesi?.id ?? '')}
                            onValueChange={(v) =>
                                v && buka({ sesi: Number(v) })
                            }
                        >
                            {pantau.daftar_sesi.map((s) => (
                                <ToggleGroupItem
                                    key={s.id}
                                    value={String(s.id)}
                                    className="h-auto flex-none rounded-lg px-3 py-1.5 text-left text-muted-foreground/70 first:rounded-l-lg last:rounded-r-lg data-[state=on]:border-foreground data-[state=on]:bg-background data-[state=on]:text-foreground data-[state=on]:ring-1 data-[state=on]:ring-foreground data-[variant=outline]:border-l"
                                >
                                    <span className="flex flex-col">
                                        <span className="flex items-center gap-1.5 font-semibold">
                                            {s.keadaan === 'dibuka' && (
                                                <span className="size-2 rounded-full bg-emerald-500" />
                                            )}
                                            {s.nama}
                                        </span>
                                        <span className="text-xs font-normal tabular-nums">
                                            {s.jam}
                                        </span>
                                    </span>
                                </ToggleGroupItem>
                            ))}
                        </ToggleGroup>

                        {sesi && (
                            <div className="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm">
                                <StatusBadge
                                    status={sesi.keadaan}
                                    label={sesi.keadaan_label}
                                    nada={NADA_KEADAAN[sesi.keadaan]}
                                />
                                <span className="text-muted-foreground">
                                    {sesi.lokasi.join(', ')}
                                    {sesi.batas_tepat_waktu &&
                                        ` · tepat waktu s.d. ${sesi.batas_tepat_waktu.replace(':', '.')}`}
                                </span>
                                <span className="font-medium tabular-nums">
                                    {hadir}/{ringkasan.total} hadir
                                </span>
                                {pantau.hari_ini &&
                                    sesi.keadaan === 'dibuka' && (
                                        <span className="text-xs text-muted-foreground">
                                            · diperbarui otomatis
                                        </span>
                                    )}
                            </div>
                        )}

                        <div className="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                            <div className="flex flex-wrap gap-1.5">
                                {SARING.filter(
                                    (s) =>
                                        s.value === 'semua' ||
                                        ringkasan.jumlah[s.value] > 0,
                                ).map((s) => (
                                    <button
                                        key={s.value}
                                        type="button"
                                        onClick={() => setSaring(s.value)}
                                        className={cn(
                                            'rounded-full border px-3 py-1 text-xs transition-colors',
                                            saring === s.value
                                                ? 'border-foreground font-bold text-foreground'
                                                : 'text-muted-foreground hover:text-foreground',
                                        )}
                                    >
                                        {s.label}{' '}
                                        <span className="tabular-nums">
                                            {s.value === 'semua'
                                                ? ringkasan.total
                                                : ringkasan.jumlah[s.value]}
                                        </span>
                                    </button>
                                ))}
                            </div>
                            <KotakCari
                                nilai={cari}
                                onCari={setCari}
                                placeholder="Cari nama, NISN, kamar…"
                            />
                        </div>

                        {!pantau.boleh_koreksi && pantau.batas_koreksi && (
                            <p className="text-xs text-muted-foreground">
                                Koreksi untuk tanggal ini sudah lewat batas
                                (paling awal{' '}
                                {formatTanggal(pantau.batas_koreksi)}
                                ). Hubungi pengelola asrama.
                            </p>
                        )}

                        {daftar.length === 0 ? (
                            <Kosong>
                                {pantau.peserta.length === 0
                                    ? 'Tidak ada peserta wajib untuk sesi ini.'
                                    : 'Tidak ada yang cocok dengan saringan.'}
                            </Kosong>
                        ) : (
                            <div className="overflow-hidden rounded-md border">
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>Nama</TableHead>
                                            <TableHead>Status</TableHead>
                                            <TableHead>Keterangan</TableHead>
                                            <TableHead className="w-28" />
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {daftar.map((p) => (
                                            <TableRow key={p.user.id}>
                                                <TableCell className="whitespace-normal">
                                                    <div className="font-medium">
                                                        {p.user.name}
                                                    </div>
                                                    <div className="text-xs text-muted-foreground">
                                                        {[
                                                            p.user.nomor_induk,
                                                            p.user.kamar,
                                                        ]
                                                            .filter(Boolean)
                                                            .join(' · ')}
                                                    </div>
                                                </TableCell>
                                                <TableCell>
                                                    <div className="flex flex-wrap items-center gap-1">
                                                        <BadgeKehadiran
                                                            status={p.status}
                                                            label={
                                                                p.status_label
                                                            }
                                                        />
                                                        {p.koreksi && (
                                                            <StatusBadge
                                                                status="manual"
                                                                label="Manual"
                                                            />
                                                        )}
                                                    </div>
                                                </TableCell>
                                                <TableCell className="whitespace-normal">
                                                    <Keterangan p={p} />
                                                </TableCell>
                                                <TableCell className="text-right">
                                                    {pantau.boleh_koreksi && (
                                                        <Button
                                                            size="sm"
                                                            variant="outline"
                                                            onClick={() =>
                                                                setKoreksi(p)
                                                            }
                                                        >
                                                            <PenLine /> Koreksi
                                                        </Button>
                                                    )}
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            </div>
                        )}
                    </>
                )}
            </div>

            <Dialog
                open={koreksi !== null}
                onOpenChange={(b) => !b && setKoreksi(null)}
            >
                {koreksi && (
                    <DialogKoreksi
                        key={koreksi.user.id}
                        p={koreksi}
                        pantau={pantau}
                        onClose={() => setKoreksi(null)}
                    />
                )}
            </Dialog>
        </>
    );
}
