import { Pencil, Plus } from 'lucide-react';
import { useState } from 'react';
import CariOpsi from '@/Components/cari-opsi';
import FormField from '@/Components/form-field';
import KonfirmasiAksi from '@/Components/konfirmasi-aksi';
import KotakCari from '@/Components/kotak-cari';
import PageHeader from '@/Components/page-header';
import DaftarApi from '@/Components/daftar-api';
import Pilihan from '@/Components/pilihan';
import StatusBadge from '@/Components/status-badge';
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
import { Tabs, TabsList, TabsTrigger } from '@/Components/ui/tabs';
import { Textarea } from '@/Components/ui/textarea';
import { useFilter } from '@/hooks/use-filter';
import { formatJam, formatWaktu, keInputWaktu, sekarang } from '@/lib/format';
import type { Opsi, Paginated, RingkasSiswa } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { useForm } from '@/hooks/use-form';
import { endpoint } from '@/lib/endpoint';
import { rute } from '@/lib/rute';
import { useReferensi } from '@/hooks/use-auth';

type Kunjungan = {
    id: number;
    siswa: RingkasSiswa;
    siswa_id: number;
    nama_pengunjung: string;
    hubungan: string;
    no_hp: string | null;
    jumlah_orang: number;
    jadwal: string;
    status: 'dijadwalkan' | 'berlangsung' | 'selesai' | 'batal';
    status_label: string;
    check_in_at: string | null;
    check_out_at: string | null;
    catatan: string | null;
    dicatat_oleh: string;
};

type Tab = 'hari-ini' | 'mendatang' | 'berlangsung' | 'riwayat';

type OpsiKunjungan = { siswa: Opsi[]; hubungan: Opsi[] };

const TAB: { value: Tab; label: string }[] = [
    { value: 'hari-ini', label: 'Hari ini' },
    { value: 'mendatang', label: 'Mendatang' },
    { value: 'berlangsung', label: 'Sedang berkunjung' },
    { value: 'riwayat', label: 'Riwayat' },
];

function DialogKunjungan({
    kunjungan,
    opsi,
    onClose,
}: {
    kunjungan: Kunjungan | null;
    opsi: OpsiKunjungan;
    onClose: () => void;
}) {
    const baru = kunjungan === null;
    const form = useForm({
        siswa_id: kunjungan ? String(kunjungan.siswa_id) : '',
        nama_pengunjung: kunjungan?.nama_pengunjung ?? '',
        hubungan: kunjungan?.hubungan ?? 'Ayah',
        no_hp: kunjungan?.no_hp ?? '',
        jumlah_orang: kunjungan?.jumlah_orang.toString() ?? '1',
        jadwal: kunjungan ? keInputWaktu(kunjungan.jadwal) : sekarang(1),
        catatan: kunjungan?.catatan ?? '',
    });

    return (
        <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-xl">
            <DialogHeader>
                <DialogTitle>
                    {baru ? 'Jadwalkan kunjungan' : 'Ubah jadwal kunjungan'}
                </DialogTitle>
                <DialogDescription>
                    Kunjungan orang tua/wali ke siswa asrama.
                </DialogDescription>
            </DialogHeader>
            <form
                className="grid gap-4 sm:grid-cols-2"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.submit(
                        baru
                            ? endpoint.kunjungan.store()
                            : endpoint.kunjungan.update(kunjungan.id),
                        {
                            onSuccess: onClose,
                        },
                    );
                }}
            >
                <FormField
                    label="Siswa yang dikunjungi"
                    error={form.errors.siswa_id}
                    className="sm:col-span-2"
                >
                    <CariOpsi
                        opsi={opsi.siswa}
                        value={form.data.siswa_id}
                        onChange={(v) => form.setData('siswa_id', v)}
                        placeholder="Pilih siswa…"
                    />
                </FormField>
                <FormField
                    label="Nama pengunjung"
                    htmlFor="nama_pengunjung"
                    error={form.errors.nama_pengunjung}
                >
                    <Input
                        id="nama_pengunjung"
                        value={form.data.nama_pengunjung}
                        onChange={(e) =>
                            form.setData('nama_pengunjung', e.target.value)
                        }
                        required
                    />
                </FormField>
                <FormField label="Hubungan" error={form.errors.hubungan}>
                    <Pilihan
                        opsi={opsi.hubungan}
                        value={form.data.hubungan}
                        onChange={(v) => form.setData('hubungan', v)}
                    />
                </FormField>
                <FormField
                    label="Nomor HP"
                    htmlFor="no_hp"
                    error={form.errors.no_hp}
                >
                    <Input
                        id="no_hp"
                        value={form.data.no_hp}
                        onChange={(e) => form.setData('no_hp', e.target.value)}
                    />
                </FormField>
                <FormField
                    label="Jumlah orang"
                    htmlFor="jumlah_orang"
                    error={form.errors.jumlah_orang}
                >
                    <Input
                        id="jumlah_orang"
                        type="number"
                        min={1}
                        max={20}
                        value={form.data.jumlah_orang}
                        onChange={(e) =>
                            form.setData('jumlah_orang', e.target.value)
                        }
                        required
                    />
                </FormField>
                <FormField
                    label="Jadwal"
                    htmlFor="jadwal"
                    error={form.errors.jadwal}
                    className="sm:col-span-2"
                >
                    <Input
                        id="jadwal"
                        type="datetime-local"
                        value={form.data.jadwal}
                        onChange={(e) => form.setData('jadwal', e.target.value)}
                        required
                    />
                </FormField>
                <FormField
                    label="Catatan"
                    htmlFor="catatan"
                    error={form.errors.catatan}
                    className="sm:col-span-2"
                >
                    <Textarea
                        id="catatan"
                        value={form.data.catatan}
                        onChange={(e) =>
                            form.setData('catatan', e.target.value)
                        }
                    />
                </FormField>
                <DialogFooter className="sm:col-span-2">
                    <Button type="button" variant="outline" onClick={onClose}>
                        Batal
                    </Button>
                    <Button
                        type="submit"
                        disabled={form.processing || form.data.siswa_id === ''}
                    >
                        {form.processing && <Spinner />} Simpan
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    );
}

export default function HalamanKunjungan({
    kunjungan,
    opsiSiswa,
}: {
    kunjungan: Paginated<Kunjungan> & { jumlah: Record<Tab, number> };
    opsiSiswa: Opsi[];
}) {
    const { filter, terapkan, keHalaman } = useFilter({
        tab: 'hari-ini' as Tab,
        q: '',
    });
    const daftar = kunjungan;
    const jumlah = kunjungan.jumlah;
    const opsi: OpsiKunjungan = {
        siswa: opsiSiswa,
        hubungan: useReferensi()?.hubunganPengunjung ?? [],
    };
    const [dialog, setDialog] = useState<{
        buka: boolean;
        data: Kunjungan | null;
    }>({ buka: false, data: null });

    return (
        <>
            <Head title="Kunjungan" />
            <div className="flex flex-col gap-4 rounded-xl border bg-card p-6 text-card-foreground shadow-xs">
                <PageHeader
                    title="Kunjungan Orang Tua"
                    description="Jadwal kunjungan dan pencatatan pengunjung datang/pulang."
                    actions={
                        <Button
                            onClick={() =>
                                setDialog({ buka: true, data: null })
                            }
                        >
                            <Plus /> Jadwalkan kunjungan
                        </Button>
                    }
                />

                <div className="flex flex-col gap-2 lg:flex-row lg:items-center lg:justify-between">
                    <Tabs
                        value={filter.tab}
                        onValueChange={(tab) => terapkan({ tab: tab as Tab })}
                    >
                        <TabsList className="h-auto flex-wrap">
                            {TAB.map((t) => (
                                <TabsTrigger key={t.value} value={t.value}>
                                    {t.label}
                                    <span className="ml-1 rounded bg-muted px-1.5 text-xs tabular-nums">
                                        {jumlah?.[t.value] ?? '…'}
                                    </span>
                                </TabsTrigger>
                            ))}
                        </TabsList>
                    </Tabs>
                    <KotakCari
                        nilai={filter.q}
                        onCari={(q) => terapkan({ q })}
                        placeholder="Cari pengunjung / siswa…"
                    />
                </div>

                <DaftarApi
                    hasil={daftar}
                    kosong="Tidak ada kunjungan pada tab ini."
                    onHalaman={keHalaman}
                >
                    {(data) => (
                        <div className="overflow-hidden rounded-md border">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Jadwal</TableHead>
                                        <TableHead>Pengunjung</TableHead>
                                        <TableHead>Siswa</TableHead>
                                        <TableHead>Status</TableHead>
                                        <TableHead className="text-right">
                                            Aksi
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {data.map((k) => (
                                        <TableRow
                                            key={k.id}
                                            className="align-top"
                                        >
                                            <TableCell>
                                                {formatWaktu(k.jadwal)}
                                            </TableCell>
                                            <TableCell className="whitespace-normal">
                                                <div className="font-medium">
                                                    {k.nama_pengunjung}
                                                </div>
                                                <div className="text-xs text-muted-foreground">
                                                    {k.hubungan} ·{' '}
                                                    {k.jumlah_orang} orang
                                                    {k.no_hp && ` · ${k.no_hp}`}
                                                </div>
                                                {k.catatan && (
                                                    <div className="text-xs text-muted-foreground">
                                                        {k.catatan}
                                                    </div>
                                                )}
                                            </TableCell>
                                            <TableCell>
                                                <Link
                                                    href={rute.profilSiswa(
                                                        k.siswa.id,
                                                    )}
                                                    className="hover:underline"
                                                >
                                                    {k.siswa.name}
                                                </Link>
                                                <div className="text-xs text-muted-foreground">
                                                    {k.siswa.kamar ?? '-'}
                                                </div>
                                            </TableCell>
                                            <TableCell>
                                                <StatusBadge
                                                    status={k.status}
                                                    label={k.status_label}
                                                />
                                                <div className="mt-1 text-xs text-muted-foreground">
                                                    {k.check_in_at &&
                                                        `Datang ${formatJam(k.check_in_at)}`}
                                                    {k.check_out_at &&
                                                        ` · Pulang ${formatJam(k.check_out_at)}`}
                                                </div>
                                            </TableCell>
                                            <TableCell>
                                                <div className="flex flex-wrap justify-end gap-1">
                                                    {k.status ===
                                                        'dijadwalkan' && (
                                                        <>
                                                            <KonfirmasiAksi
                                                                aksi={endpoint.kunjungan.proses(
                                                                    k.id,
                                                                    'check-in',
                                                                )}
                                                                label="Datang"
                                                                judul={`${k.nama_pengunjung} sudah datang?`}
                                                                deskripsi="Waktu kedatangan dicatat sekarang."
                                                            />
                                                            <Button
                                                                size="icon"
                                                                variant="ghost"
                                                                aria-label="Ubah jadwal"
                                                                onClick={() =>
                                                                    setDialog({
                                                                        buka: true,
                                                                        data: k,
                                                                    })
                                                                }
                                                            >
                                                                <Pencil />
                                                            </Button>
                                                            <KonfirmasiAksi
                                                                aksi={endpoint.kunjungan.proses(
                                                                    k.id,
                                                                    'batal',
                                                                )}
                                                                label="Batal"
                                                                judul="Batalkan kunjungan ini?"
                                                                labelKonfirmasi="Ya, batalkan"
                                                                berbahaya
                                                            />
                                                        </>
                                                    )}
                                                    {k.status ===
                                                        'berlangsung' && (
                                                        <KonfirmasiAksi
                                                            aksi={endpoint.kunjungan.proses(
                                                                k.id,
                                                                'check-out',
                                                            )}
                                                            label="Pulang"
                                                            judul={`${k.nama_pengunjung} sudah pulang?`}
                                                            deskripsi="Waktu pulang dicatat sekarang."
                                                        />
                                                    )}
                                                </div>
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </div>
                    )}
                </DaftarApi>
            </div>

            <Dialog
                open={dialog.buka}
                onOpenChange={(buka) => setDialog((d) => ({ ...d, buka }))}
            >
                {dialog.buka && (
                    <DialogKunjungan
                        key={dialog.data?.id ?? 'baru'}
                        kunjungan={dialog.data}
                        opsi={opsi}
                        onClose={() => setDialog({ buka: false, data: null })}
                    />
                )}
            </Dialog>
        </>
    );
}
