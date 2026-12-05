import { Head } from '@inertiajs/react';
import {
    AlertTriangle,
    CalendarClock,
    Clock,
    MapPin,
    Pencil,
    Plus,
    Trash2,
} from 'lucide-react';
import { useState } from 'react';
import FormField from '@/Components/form-field';
import InputError from '@/Components/input-error';
import KonfirmasiAksi from '@/Components/konfirmasi-aksi';
import Kosong from '@/Components/kosong';
import PageHeader from '@/Components/page-header';
import Pilihan from '@/Components/pilihan';
import StatusBadge from '@/Components/status-badge';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/Components/ui/dialog';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Spinner } from '@/Components/ui/spinner';
import { Switch } from '@/Components/ui/switch';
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
import { cn } from '@/lib/utils';
import type { Daftar, Opsi } from '@/types';

type GedungSesi = {
    id: number;
    kode: string;
    nama: string;
    punya_area: boolean;
    is_active: boolean;
};

type Sesi = {
    id: number;
    nama: string;
    kategori: string[];
    kategori_label: string;
    peruntukan: 'L' | 'P' | null;
    peruntukan_label: string | null;
    hari: number[];
    hari_label: string;
    jam_mulai: string;
    jam_selesai: string;
    batas_tepat_waktu: string | null;
    keterangan: string | null;
    is_active: boolean;
    gedung: GedungSesi[];
    hari_ini: 'belum_dibuka' | 'dibuka' | 'ditutup' | null;
    hari_ini_label: string | null;
};

type OpsiGedung = Opsi & {
    kode: string;
    jenis: string;
    punya_area: boolean;
    is_active: boolean;
};

type Props = {
    sesi: Daftar<Sesi>;
    opsiGedung: OpsiGedung[];
    sekarang: { iso: string; label: string };
};

const HARI_SINGKAT = ['', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'];
const HARI_NAMA = [
    '',
    'Senin',
    'Selasa',
    'Rabu',
    'Kamis',
    'Jumat',
    'Sabtu',
    'Minggu',
];

/** Sama dengan App\Support\Hari::label(): "Setiap hari", "Senin–Sabtu", "Sen, Rab, Jum". */
function labelHari(hari: number[]): string {
    const h = [...new Set(hari)]
        .filter((x) => x >= 1 && x <= 7)
        .sort((a, b) => a - b);
    if (h.length === 0) return '-';
    if (h.length === 7) return 'Setiap hari';
    if (h.length === 1) return HARI_NAMA[h[0]];
    if (h.length >= 3 && h[h.length - 1] - h[0] === h.length - 1) {
        return `${HARI_NAMA[h[0]]}–${HARI_NAMA[h[h.length - 1]]}`;
    }
    return h.map((x) => HARI_SINGKAT[x]).join(', ');
}

/** "06:30" → "06.30" (penulisan jam bahasa Indonesia). */
const jam = (j: string | null) => (j ? j.replace(':', '.') : '');

const NADA_KEADAAN = {
    dibuka: 'sukses',
    belum_dibuka: 'info',
    ditutup: 'netral',
} as const;

const PILIHAN_HARI = [
    { label: 'Sen–Jum', hari: [1, 2, 3, 4, 5] },
    { label: 'Sen–Sab', hari: [1, 2, 3, 4, 5, 6] },
    { label: 'Setiap hari', hari: [1, 2, 3, 4, 5, 6, 7] },
];

const PERUNTUKAN: Opsi[] = [
    { value: 'L', label: 'Putra saja' },
    { value: 'P', label: 'Putri saja' },
];

function DialogSesi({
    sesi,
    opsiGedung,
    onClose,
}: {
    sesi: Sesi | null;
    opsiGedung: OpsiGedung[];
    onClose: () => void;
}) {
    const baru = sesi === null;
    // Sesi SiBoard selalu untuk siswa asrama; presensi pegawai ada di aplikasi Presensi Pegawai.
    const form = useForm({
        nama: sesi?.nama ?? '',
        peruntukan: (sesi?.peruntukan ?? '') as string,
        hari: sesi?.hari ?? [1, 2, 3, 4, 5, 6, 7],
        jam_mulai: sesi?.jam_mulai ?? '',
        jam_selesai: sesi?.jam_selesai ?? '',
        batas_tepat_waktu: sesi?.batas_tepat_waktu ?? '',
        gedung_ids: sesi?.gedung.map((g) => g.id) ?? ([] as number[]),
        keterangan: sesi?.keterangan ?? '',
        is_active: sesi?.is_active ?? true,
    });
    const { data, setData } = form;

    // Error elemen array (mis. "hari.0") ditampilkan pada field induknya.
    const galat = (kolom: string): string | undefined => {
        if (form.errors[kolom]) return form.errors[kolom];
        const kunci = Object.keys(form.errors).find((k) =>
            k.startsWith(`${kolom}.`),
        );
        return kunci ? form.errors[kunci] : undefined;
    };

    const ubahGedung = (id: number, pilih: boolean) =>
        setData(
            'gedung_ids',
            pilih
                ? [...data.gedung_ids, id]
                : data.gedung_ids.filter((g) => g !== id),
        );

    const gedungTanpaArea = opsiGedung.filter(
        (g) => data.gedung_ids.includes(Number(g.value)) && !g.punya_area,
    );

    const ringkasan =
        data.jam_mulai && data.jam_selesai
            ? [
                  labelHari(data.hari),
                  `dibuka ${jam(data.jam_mulai)}`,
                  data.batas_tepat_waktu
                      ? `terlambat setelah ${jam(data.batas_tepat_waktu)}`
                      : 'tanpa status terlambat',
                  `ditutup ${jam(data.jam_selesai)}`,
              ].join(' · ')
            : null;

    return (
        <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
            <DialogHeader>
                <DialogTitle>{baru ? 'Tambah sesi' : 'Ubah sesi'}</DialogTitle>
                <DialogDescription>
                    Presensi hanya diterima saat sesi dibuka, menurut jam server
                    (bukan jam HP), dan dari dalam area salah satu lokasi.
                </DialogDescription>
            </DialogHeader>

            <form
                className="grid gap-5 sm:grid-cols-6"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.submit(
                        baru
                            ? endpoint.sesiPresensi.store()
                            : endpoint.sesiPresensi.update(sesi.id),
                        { onSuccess: onClose },
                    );
                }}
            >
                <FormField
                    label="Nama sesi"
                    htmlFor="nama"
                    error={form.errors.nama}
                    className="sm:col-span-6"
                >
                    <Input
                        id="nama"
                        value={data.nama}
                        maxLength={100}
                        placeholder="mis. Sesi Pagi, Subuh Berjamaah, Apel Malam"
                        onChange={(e) => setData('nama', e.target.value)}
                        required
                    />
                </FormField>

                <FormField
                    label="Peruntukan"
                    error={form.errors.peruntukan}
                    hint="Sesi ini wajib bagi siswa asrama. Pilih putra/putri bila mis. apel malam putra & putri di jam yang sama tapi gedung berbeda."
                    className="sm:col-span-6"
                >
                    <Pilihan
                        opsi={PERUNTUKAN}
                        value={data.peruntukan}
                        onChange={(v) => setData('peruntukan', v)}
                        kosongLabel="Semua siswa (putra & putri)"
                    />
                </FormField>

                <div className="grid gap-2 sm:col-span-6">
                    <div className="flex items-baseline justify-between gap-3">
                        <Label>Hari</Label>
                        <span className="text-xs text-muted-foreground">
                            {data.hari.length === 0
                                ? 'Belum ada hari dipilih'
                                : labelHari(data.hari)}
                        </span>
                    </div>
                    <ToggleGroup
                        type="multiple"
                        variant="outline"
                        aria-label="Hari berlaku"
                        className="grid w-full grid-cols-7 gap-1.5 data-[variant=outline]:shadow-none sm:gap-2"
                        value={data.hari.map(String)}
                        onValueChange={(v) =>
                            setData(
                                'hari',
                                v.map(Number).sort((a, b) => a - b),
                            )
                        }
                    >
                        {[1, 2, 3, 4, 5, 6, 7].map((h) => (
                            <ToggleGroupItem
                                key={h}
                                value={String(h)}
                                aria-label={HARI_NAMA[h]}
                                className="h-10 w-full rounded-lg bg-background text-muted-foreground/60 first:rounded-l-lg last:rounded-r-lg data-[state=on]:border-foreground data-[state=on]:bg-background data-[state=on]:font-bold data-[state=on]:text-foreground data-[state=on]:ring-1 data-[state=on]:ring-foreground data-[variant=outline]:border-l"
                            >
                                {HARI_SINGKAT[h]}
                            </ToggleGroupItem>
                        ))}
                    </ToggleGroup>
                    <div className="flex flex-wrap items-center gap-2">
                        <span className="text-xs text-muted-foreground">
                            Pilih cepat:
                        </span>
                        {PILIHAN_HARI.map((p) => {
                            const terpilih = p.hari.join() === data.hari.join();
                            return (
                                <Button
                                    key={p.label}
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    aria-pressed={terpilih}
                                    className={cn(
                                        'h-7 rounded-full px-3 text-xs',
                                        terpilih
                                            ? 'border-foreground font-bold text-foreground'
                                            : 'text-muted-foreground/60',
                                    )}
                                    onClick={() => setData('hari', p.hari)}
                                >
                                    {p.label}
                                </Button>
                            );
                        })}
                    </div>
                    <InputError message={galat('hari')} />
                </div>

                <FormField
                    label="Jam buka"
                    htmlFor="jam_mulai"
                    error={form.errors.jam_mulai}
                    className="sm:col-span-2"
                >
                    <Input
                        id="jam_mulai"
                        type="time"
                        step={60}
                        value={data.jam_mulai}
                        onChange={(e) => setData('jam_mulai', e.target.value)}
                        required
                    />
                </FormField>
                <FormField
                    label="Batas tepat waktu"
                    htmlFor="batas_tepat_waktu"
                    error={form.errors.batas_tepat_waktu}
                    hint="Opsional. Setelah jam ini tercatat terlambat."
                    className="sm:col-span-2"
                >
                    <Input
                        id="batas_tepat_waktu"
                        type="time"
                        step={60}
                        value={data.batas_tepat_waktu}
                        onChange={(e) =>
                            setData('batas_tepat_waktu', e.target.value)
                        }
                    />
                </FormField>
                <FormField
                    label="Jam tutup"
                    htmlFor="jam_selesai"
                    error={form.errors.jam_selesai}
                    className="sm:col-span-2"
                >
                    <Input
                        id="jam_selesai"
                        type="time"
                        step={60}
                        value={data.jam_selesai}
                        onChange={(e) => setData('jam_selesai', e.target.value)}
                        required
                    />
                </FormField>

                <div className="grid gap-2 sm:col-span-6">
                    <Label>Lokasi presensi yang sah</Label>
                    {opsiGedung.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            Belum ada gedung. Tambahkan di Master Data → Gedung
                            & Area.
                        </p>
                    ) : (
                        <div className="grid max-h-52 gap-1 overflow-y-auto rounded-md border p-2 sm:grid-cols-2">
                            {opsiGedung.map((g) => {
                                const id = Number(g.value);
                                return (
                                    <label
                                        key={g.value}
                                        htmlFor={`gedung-${g.value}`}
                                        className="flex cursor-pointer items-start gap-2 rounded-md px-2 py-1.5 text-sm hover:bg-muted"
                                    >
                                        <Checkbox
                                            id={`gedung-${g.value}`}
                                            className="mt-0.5"
                                            checked={data.gedung_ids.includes(
                                                id,
                                            )}
                                            onCheckedChange={(v) =>
                                                ubahGedung(id, v === true)
                                            }
                                        />
                                        <span className="min-w-0">
                                            <span className="block truncate font-medium">
                                                {g.label}
                                            </span>
                                            <span className="block text-xs text-muted-foreground">
                                                {g.jenis} · {g.kode}
                                                {!g.is_active && ' · nonaktif'}
                                                {!g.punya_area && (
                                                    <span className="text-amber-600 dark:text-amber-400">
                                                        {' '}
                                                        · area belum diatur
                                                    </span>
                                                )}
                                            </span>
                                        </span>
                                    </label>
                                );
                            })}
                        </div>
                    )}
                    {gedungTanpaArea.length > 0 && (
                        <p className="flex items-start gap-1.5 text-xs text-amber-700 dark:text-amber-400">
                            <AlertTriangle className="mt-0.5 size-3.5 shrink-0" />
                            {gedungTanpaArea.map((g) => g.label).join(', ')}{' '}
                            belum punya area (poligon), jadi presensi di sana
                            belum bisa diterima. Atur di Gedung & Area.
                        </p>
                    )}
                    <InputError message={galat('gedung_ids')} />
                </div>

                <FormField
                    label="Keterangan"
                    htmlFor="keterangan"
                    error={form.errors.keterangan}
                    className="sm:col-span-6"
                >
                    <Textarea
                        id="keterangan"
                        rows={2}
                        value={data.keterangan}
                        placeholder="Opsional, mis. sholat subuh berjamaah di masjid."
                        onChange={(e) => setData('keterangan', e.target.value)}
                    />
                </FormField>

                <div className="flex items-center gap-3 sm:col-span-6">
                    <Switch
                        id="is_active"
                        checked={data.is_active}
                        onCheckedChange={(v) => setData('is_active', v)}
                    />
                    <Label htmlFor="is_active">
                        Aktif (nonaktifkan untuk libur panjang tanpa menghapus)
                    </Label>
                </div>

                {ringkasan && (
                    <p className="rounded-md bg-muted px-3 py-2 text-xs text-muted-foreground sm:col-span-6">
                        <CalendarClock className="mr-1.5 inline size-3.5 align-[-2px]" />
                        {ringkasan}
                    </p>
                )}

                <DialogFooter className="sm:col-span-6">
                    <Button type="button" variant="outline" onClick={onClose}>
                        Batal
                    </Button>
                    <Button type="submit" disabled={form.processing}>
                        {form.processing && <Spinner />} Simpan
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    );
}

export default function HalamanSesiPresensi({
    sesi,
    opsiGedung,
    sekarang,
}: Props) {
    const [dialog, setDialog] = useState<{
        buka: boolean;
        data: Sesi | null;
    }>({ buka: false, data: null });
    const daftar = sesi.data;

    const dibuka = sesi.data.filter((s) => s.hari_ini === 'dibuka');

    return (
        <>
            <Head title="Sesi Presensi" />
            <div className="flex flex-col gap-4 rounded-xl border bg-card p-6 text-card-foreground shadow-xs">
                <PageHeader
                    title="Sesi Presensi"
                    description="Atur jendela waktu presensi siswa asrama. Di luar sesi, tombol presensi tidak bisa dipakai. Presensi guru & karyawan ada di aplikasi Presensi Pegawai."
                    actions={
                        <Button
                            onClick={() =>
                                setDialog({ buka: true, data: null })
                            }
                        >
                            <Plus /> Tambah sesi
                        </Button>
                    }
                />

                <div className="flex flex-col gap-3 rounded-md border bg-muted/40 px-4 py-3 text-sm sm:flex-row sm:items-center sm:justify-between">
                    <span className="flex items-center gap-2">
                        <Clock className="size-4 text-muted-foreground" />
                        <span>
                            Jam server:{' '}
                            <span className="font-medium">
                                {sekarang.label}
                            </span>
                        </span>
                    </span>
                    <span className="text-xs text-muted-foreground">
                        {dibuka.length > 0
                            ? `Sedang dibuka: ${dibuka.map((s) => s.nama).join(', ')}`
                            : 'Tidak ada sesi yang sedang dibuka.'}
                    </span>
                </div>

                {sesi.data.length === 0 ? (
                    <Kosong>
                        Belum ada sesi presensi. Tambahkan sesi pertama, mis.
                        "Subuh Berjamaah" 04.15–05.00 atau "Apel Malam"
                        21.00–21.30.
                    </Kosong>
                ) : (
                    <div className="overflow-hidden rounded-md border">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Sesi</TableHead>
                                    <TableHead>Peserta</TableHead>
                                    <TableHead>Hari</TableHead>
                                    <TableHead>Jam</TableHead>
                                    <TableHead>Lokasi</TableHead>
                                    <TableHead>Status</TableHead>
                                    <TableHead className="w-24" />
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {daftar.map((s) => (
                                    <TableRow
                                        key={s.id}
                                        className={cn(
                                            !s.is_active && 'opacity-60',
                                        )}
                                    >
                                        <TableCell className="whitespace-normal">
                                            <div className="font-medium">
                                                {s.nama}
                                            </div>
                                            {s.keterangan && (
                                                <div className="max-w-64 text-xs text-muted-foreground">
                                                    {s.keterangan}
                                                </div>
                                            )}
                                        </TableCell>
                                        <TableCell className="whitespace-normal">
                                            {s.peruntukan_label ? (
                                                <StatusBadge
                                                    status={s.peruntukan ?? ''}
                                                    label={s.peruntukan_label}
                                                    nada="info"
                                                />
                                            ) : (
                                                'Semua siswa'
                                            )}
                                        </TableCell>
                                        <TableCell>{s.hari_label}</TableCell>
                                        <TableCell>
                                            <div className="font-medium tabular-nums">
                                                {jam(s.jam_mulai)}–
                                                {jam(s.jam_selesai)}
                                            </div>
                                            <div className="text-xs text-muted-foreground">
                                                {s.batas_tepat_waktu
                                                    ? `Tepat waktu s.d. ${jam(s.batas_tepat_waktu)}`
                                                    : 'Tanpa status terlambat'}
                                            </div>
                                        </TableCell>
                                        <TableCell className="whitespace-normal">
                                            <ul className="space-y-0.5 text-sm">
                                                {s.gedung.map((g) => (
                                                    <li
                                                        key={g.id}
                                                        className="flex items-center gap-1.5"
                                                    >
                                                        {g.punya_area ? (
                                                            <MapPin className="size-3.5 shrink-0 text-muted-foreground" />
                                                        ) : (
                                                            <AlertTriangle
                                                                className="size-3.5 shrink-0 text-amber-600"
                                                                aria-label="Area belum diatur"
                                                            />
                                                        )}
                                                        <span
                                                            className={cn(
                                                                !g.punya_area &&
                                                                    'text-amber-700 dark:text-amber-400',
                                                            )}
                                                            title={
                                                                g.punya_area
                                                                    ? undefined
                                                                    : 'Area belum diatur: presensi di gedung ini belum bisa diterima'
                                                            }
                                                        >
                                                            {g.nama}
                                                        </span>
                                                    </li>
                                                ))}
                                            </ul>
                                        </TableCell>
                                        <TableCell>
                                            <div className="flex flex-col gap-1">
                                                <StatusBadge
                                                    status={
                                                        s.is_active
                                                            ? 'aktif'
                                                            : 'nonaktif'
                                                    }
                                                    label={
                                                        s.is_active
                                                            ? 'Aktif'
                                                            : 'Nonaktif'
                                                    }
                                                />
                                                {s.hari_ini &&
                                                    s.hari_ini_label && (
                                                        <StatusBadge
                                                            status={s.hari_ini}
                                                            label={
                                                                s.hari_ini_label
                                                            }
                                                            nada={
                                                                NADA_KEADAAN[
                                                                    s.hari_ini
                                                                ]
                                                            }
                                                        />
                                                    )}
                                            </div>
                                        </TableCell>
                                        <TableCell>
                                            <div className="flex justify-end gap-1">
                                                <Button
                                                    size="icon"
                                                    variant="ghost"
                                                    aria-label={`Ubah ${s.nama}`}
                                                    onClick={() =>
                                                        setDialog({
                                                            buka: true,
                                                            data: s,
                                                        })
                                                    }
                                                >
                                                    <Pencil />
                                                </Button>
                                                <KonfirmasiAksi
                                                    aksi={endpoint.sesiPresensi.destroy(
                                                        s.id,
                                                    )}
                                                    judul={`Hapus sesi "${s.nama}"?`}
                                                    deskripsi="Untuk libur sementara, cukup nonaktifkan sesi supaya pengaturannya tidak hilang."
                                                    labelKonfirmasi="Hapus"
                                                    berbahaya
                                                    trigger={
                                                        <Button
                                                            size="icon"
                                                            variant="ghost"
                                                            aria-label={`Hapus ${s.nama}`}
                                                        >
                                                            <Trash2 />
                                                        </Button>
                                                    }
                                                />
                                            </div>
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </div>
                )}
            </div>

            <Dialog
                open={dialog.buka}
                onOpenChange={(buka) => setDialog((d) => ({ ...d, buka }))}
            >
                {dialog.buka && (
                    <DialogSesi
                        key={dialog.data?.id ?? 'baru'}
                        sesi={dialog.data}
                        opsiGedung={opsiGedung}
                        onClose={() => setDialog({ buka: false, data: null })}
                    />
                )}
            </Dialog>
        </>
    );
}
