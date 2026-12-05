import { Pencil, Plus } from 'lucide-react';
import { useState } from 'react';
import CariOpsi from '@/Components/cari-opsi';
import FormField from '@/Components/form-field';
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
import { Checkbox } from '@/Components/ui/checkbox';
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
import { useFilter } from '@/hooks/use-filter';
import { formatWaktu, keInputWaktu, sekarang, besokPagi } from '@/lib/format';
import type { Opsi, Paginated, RingkasSiswa } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { useForm } from '@/hooks/use-form';
import { endpoint } from '@/lib/endpoint';
import { rute } from '@/lib/rute';
import { useReferensi } from '@/hooks/use-auth';

type Catatan = {
    id: number;
    siswa: RingkasSiswa;
    siswa_id: number;
    tanggal: string;
    keluhan: string;
    suhu: string | null;
    tindakan: string | null;
    status: string;
    status_label: string;
    dicatat_oleh: string;
    izin_sakit: {
        id: number;
        sampai: string;
        status: string;
        status_label: string;
    } | null;
};

type OpsiKesehatan = { siswa: Opsi[]; status: Opsi[] };

function DialogCatatan({
    catatan,
    opsi,
    onClose,
}: {
    catatan: Catatan | null;
    opsi: OpsiKesehatan;
    onClose: () => void;
}) {
    const baru = catatan === null;
    const form = useForm({
        siswa_id: catatan ? String(catatan.siswa_id) : '',
        tanggal: catatan ? keInputWaktu(catatan.tanggal) : sekarang(),
        keluhan: catatan?.keluhan ?? '',
        suhu: catatan?.suhu ?? '',
        tindakan: catatan?.tindakan ?? '',
        status: catatan?.status ?? 'observasi',
        beri_izin: catatan?.izin_sakit?.status === 'disetujui',
        izin_sakit_sampai: catatan?.izin_sakit
            ? keInputWaktu(catatan.izin_sakit.sampai)
            : besokPagi(),
    });
    const bisaIzin = ['istirahat', 'dirujuk'].includes(form.data.status);

    return (
        <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-xl">
            <DialogHeader>
                <DialogTitle>
                    {baru
                        ? 'Catat keluhan kesehatan'
                        : 'Perbarui catatan kesehatan'}
                </DialogTitle>
                <DialogDescription>
                    Ubah status menjadi “Sembuh” bila siswa sudah pulih.
                </DialogDescription>
            </DialogHeader>
            <form
                className="grid gap-4 sm:grid-cols-2"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.transform(
                        ({ beri_izin, izin_sakit_sampai, ...d }) => ({
                            ...d,
                            izin_sakit_sampai:
                                beri_izin && bisaIzin ? izin_sakit_sampai : '',
                        }),
                    );
                    form.submit(
                        baru
                            ? endpoint.kesehatan.store()
                            : endpoint.kesehatan.update(catatan.id),
                        {
                            onSuccess: onClose,
                        },
                    );
                }}
            >
                <FormField
                    label="Siswa"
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
                    label="Waktu"
                    htmlFor="tanggal"
                    error={form.errors.tanggal}
                >
                    <Input
                        id="tanggal"
                        type="datetime-local"
                        value={form.data.tanggal}
                        onChange={(e) =>
                            form.setData('tanggal', e.target.value)
                        }
                        required
                    />
                </FormField>
                <FormField
                    label="Suhu tubuh (°C)"
                    htmlFor="suhu"
                    error={form.errors.suhu}
                >
                    <Input
                        id="suhu"
                        type="number"
                        step="0.1"
                        min={30}
                        max={45}
                        value={form.data.suhu}
                        onChange={(e) => form.setData('suhu', e.target.value)}
                    />
                </FormField>
                <FormField
                    label="Keluhan"
                    htmlFor="keluhan"
                    error={form.errors.keluhan}
                    className="sm:col-span-2"
                >
                    <Textarea
                        id="keluhan"
                        value={form.data.keluhan}
                        onChange={(e) =>
                            form.setData('keluhan', e.target.value)
                        }
                        required
                    />
                </FormField>
                <FormField
                    label="Tindakan / obat"
                    htmlFor="tindakan"
                    error={form.errors.tindakan}
                    className="sm:col-span-2"
                >
                    <Textarea
                        id="tindakan"
                        value={form.data.tindakan}
                        onChange={(e) =>
                            form.setData('tindakan', e.target.value)
                        }
                    />
                </FormField>
                <FormField label="Status" error={form.errors.status}>
                    <Pilihan
                        opsi={opsi.status}
                        value={form.data.status}
                        onChange={(v) => form.setData('status', v)}
                    />
                </FormField>
                {bisaIzin && (
                    <div className="grid gap-2 rounded-md border p-3 sm:col-span-2">
                        <label
                            htmlFor="beri_izin"
                            className="flex cursor-pointer items-center gap-2 text-sm font-medium"
                        >
                            <Checkbox
                                id="beri_izin"
                                checked={form.data.beri_izin}
                                onCheckedChange={(v) =>
                                    form.setData('beri_izin', v === true)
                                }
                            />
                            Beri izin sakit (tidak wajib presensi)
                        </label>
                        {form.data.beri_izin && (
                            <FormField
                                label="Izin sakit sampai"
                                htmlFor="izin_sakit_sampai"
                                error={form.errors.izin_sakit_sampai}
                                hint="Semua sesi presensi sampai waktu ini tercatat sakit. Saat status diubah ke Sembuh, izinnya selesai otomatis."
                            >
                                <Input
                                    id="izin_sakit_sampai"
                                    type="datetime-local"
                                    required
                                    value={form.data.izin_sakit_sampai}
                                    onChange={(e) =>
                                        form.setData(
                                            'izin_sakit_sampai',
                                            e.target.value,
                                        )
                                    }
                                />
                            </FormField>
                        )}
                        {!form.data.beri_izin &&
                            form.errors.izin_sakit_sampai && (
                                <p className="text-xs font-medium text-destructive">
                                    {form.errors.izin_sakit_sampai}
                                </p>
                            )}
                    </div>
                )}
                {!bisaIzin && catatan?.izin_sakit?.status === 'disetujui' && (
                    <p className="text-xs text-muted-foreground sm:col-span-2">
                        {form.data.status === 'sembuh'
                            ? 'Izin sakit siswa ini akan ditandai selesai.'
                            : 'Izin sakit yang berjalan tidak diubah.'}
                    </p>
                )}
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

export default function HalamanKesehatan({
    catatan,
    opsiSiswa,
}: {
    catatan: Paginated<Catatan>;
    opsiSiswa: Opsi[];
}) {
    const { filter, terapkan, keHalaman } = useFilter({
        q: '',
        status: 'aktif',
    });
    const daftar = catatan;
    const opsi: OpsiKesehatan = {
        siswa: opsiSiswa,
        status: useReferensi()?.statusKesehatan ?? [],
    };
    const [dialog, setDialog] = useState<{
        buka: boolean;
        data: Catatan | null;
    }>({ buka: false, data: null });

    return (
        <>
            <Head title="Kesehatan" />
            <div className="flex flex-col gap-4 rounded-xl border bg-card p-6 text-card-foreground shadow-xs">
                <PageHeader
                    title="Kesehatan Siswa"
                    description="Keluhan kesehatan, tindakan, dan pemantauan siswa yang sakit."
                    actions={
                        <Button
                            onClick={() =>
                                setDialog({ buka: true, data: null })
                            }
                        >
                            <Plus /> Catat keluhan
                        </Button>
                    }
                />

                <div className="flex flex-col gap-2 sm:flex-row">
                    <KotakCari
                        nilai={filter.q}
                        onCari={(q) => terapkan({ q })}
                        placeholder="Cari nama / NIS…"
                    />
                    <Pilihan
                        className="sm:w-56"
                        opsi={[
                            { value: 'aktif', label: 'Belum sembuh' },
                            ...opsi.status,
                            { value: 'semua', label: 'Semua status' },
                        ]}
                        value={filter.status}
                        onChange={(status) => terapkan({ status })}
                    />
                </div>

                <DaftarApi
                    hasil={daftar}
                    kosong="Tidak ada catatan kesehatan yang cocok."
                    onHalaman={keHalaman}
                >
                    {(data) => (
                        <div className="overflow-hidden rounded-md border">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Waktu</TableHead>
                                        <TableHead>Siswa</TableHead>
                                        <TableHead>
                                            Keluhan & tindakan
                                        </TableHead>
                                        <TableHead>Status</TableHead>
                                        <TableHead className="w-12" />
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {data.map((c) => (
                                        <TableRow
                                            key={c.id}
                                            className="align-top"
                                        >
                                            <TableCell>
                                                {formatWaktu(c.tanggal)}
                                            </TableCell>
                                            <TableCell>
                                                <Link
                                                    href={rute.profilSiswa(
                                                        c.siswa.id,
                                                    )}
                                                    className="font-medium hover:underline"
                                                >
                                                    {c.siswa.name}
                                                </Link>
                                                <div className="text-xs text-muted-foreground">
                                                    {c.siswa.kamar ?? '-'}
                                                </div>
                                            </TableCell>
                                            <TableCell className="max-w-96 whitespace-normal">
                                                <div>
                                                    {c.keluhan}
                                                    {c.suhu && (
                                                        <span className="text-muted-foreground">
                                                            {' '}
                                                            · {c.suhu}°C
                                                        </span>
                                                    )}
                                                </div>
                                                {c.tindakan && (
                                                    <div className="text-xs text-muted-foreground">
                                                        Tindakan: {c.tindakan}
                                                    </div>
                                                )}
                                            </TableCell>
                                            <TableCell>
                                                <StatusBadge
                                                    status={c.status}
                                                    label={c.status_label}
                                                />
                                                {c.izin_sakit && (
                                                    <div className="mt-1 text-xs">
                                                        Izin sakit{' '}
                                                        {c.izin_sakit.status ===
                                                        'disetujui'
                                                            ? `s.d. ${formatWaktu(c.izin_sakit.sampai)}`
                                                            : c.izin_sakit.status_label.toLowerCase()}
                                                    </div>
                                                )}
                                                <div className="mt-1 text-xs text-muted-foreground">
                                                    {c.dicatat_oleh}
                                                </div>
                                            </TableCell>
                                            <TableCell>
                                                <Button
                                                    size="icon"
                                                    variant="ghost"
                                                    aria-label="Perbarui"
                                                    onClick={() =>
                                                        setDialog({
                                                            buka: true,
                                                            data: c,
                                                        })
                                                    }
                                                >
                                                    <Pencil />
                                                </Button>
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
                    <DialogCatatan
                        key={dialog.data?.id ?? 'baru'}
                        catatan={dialog.data}
                        opsi={opsi}
                        onClose={() => setDialog({ buka: false, data: null })}
                    />
                )}
            </Dialog>
        </>
    );
}
