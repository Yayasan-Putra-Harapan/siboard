import { Head } from '@inertiajs/react';
import { Pencil, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import FormField from '@/Components/form-field';
import KonfirmasiAksi from '@/Components/konfirmasi-aksi';
import PageHeader from '@/Components/page-header';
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
import type { Daftar, Opsi } from '@/types';
import DaftarApi from '@/Components/daftar-api';
import { useForm } from '@/hooks/use-form';
import { endpoint } from '@/lib/endpoint';
import { useReferensi } from '@/hooks/use-auth';

type Kategori = {
    id: number;
    nama: string;
    tingkat: string;
    tingkat_label: string;
    poin: number;
    keterangan: string | null;
    is_active: boolean;
    dipakai: number;
};

type OpsiKategori = { tingkat: Opsi[] };

function DialogKategori({
    kategori,
    opsi,
    onClose,
}: {
    kategori: Kategori | null;
    opsi: OpsiKategori;
    onClose: () => void;
}) {
    const baru = kategori === null;
    const form = useForm({
        nama: kategori?.nama ?? '',
        tingkat: kategori?.tingkat ?? 'ringan',
        poin: kategori?.poin.toString() ?? '5',
        keterangan: kategori?.keterangan ?? '',
        is_active: kategori?.is_active ?? true,
    });

    return (
        <DialogContent>
            <DialogHeader>
                <DialogTitle>
                    {baru ? 'Tambah kategori' : 'Ubah kategori'}
                </DialogTitle>
                <DialogDescription>
                    Mengubah poin tidak mengubah pelanggaran yang sudah tercatat
                    (poin disalin saat dicatat).
                </DialogDescription>
            </DialogHeader>
            <form
                className="grid gap-4 sm:grid-cols-2"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.submit(
                        baru
                            ? endpoint.kategoriPelanggaran.store()
                            : endpoint.kategoriPelanggaran.update(kategori.id),
                        {
                            onSuccess: onClose,
                        },
                    );
                }}
            >
                <FormField
                    label="Nama pelanggaran"
                    htmlFor="nama"
                    error={form.errors.nama}
                    className="sm:col-span-2"
                >
                    <Input
                        id="nama"
                        value={form.data.nama}
                        onChange={(e) => form.setData('nama', e.target.value)}
                        required
                    />
                </FormField>
                <FormField label="Tingkat" error={form.errors.tingkat}>
                    <Pilihan
                        opsi={opsi.tingkat}
                        value={form.data.tingkat}
                        onChange={(v) => form.setData('tingkat', v)}
                    />
                </FormField>
                <FormField label="Poin" htmlFor="poin" error={form.errors.poin}>
                    <Input
                        id="poin"
                        type="number"
                        min={1}
                        value={form.data.poin}
                        onChange={(e) => form.setData('poin', e.target.value)}
                        required
                    />
                </FormField>
                <FormField
                    label="Keterangan"
                    htmlFor="keterangan"
                    error={form.errors.keterangan}
                    className="sm:col-span-2"
                >
                    <Textarea
                        id="keterangan"
                        value={form.data.keterangan}
                        onChange={(e) =>
                            form.setData('keterangan', e.target.value)
                        }
                    />
                </FormField>
                <div className="flex items-center gap-3">
                    <Switch
                        id="is_active"
                        checked={form.data.is_active}
                        onCheckedChange={(v) => form.setData('is_active', v)}
                    />
                    <Label htmlFor="is_active">
                        Aktif (bisa dipilih saat mencatat)
                    </Label>
                </div>
                <DialogFooter className="sm:col-span-2">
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

export default function HalamanKategoriPelanggaran({
    kategori,
}: {
    kategori: Daftar<Kategori>;
}) {
    const daftar = kategori;
    const opsi: OpsiKategori = {
        tingkat: useReferensi()?.tingkatPelanggaran ?? [],
    };
    const [dialog, setDialog] = useState<{
        buka: boolean;
        data: Kategori | null;
    }>({ buka: false, data: null });

    return (
        <>
            <Head title="Kategori Pelanggaran" />
            <div className="flex flex-col gap-4 rounded-xl border bg-card p-6 text-card-foreground shadow-xs">
                <PageHeader
                    title="Kategori Pelanggaran"
                    description="Daftar pelanggaran tata tertib asrama beserta poinnya."
                    actions={
                        <Button
                            onClick={() =>
                                setDialog({ buka: true, data: null })
                            }
                        >
                            <Plus /> Tambah kategori
                        </Button>
                    }
                />

                <DaftarApi hasil={daftar}>
                    {(kategori) => (
                        <div className="overflow-hidden rounded-md border">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Pelanggaran</TableHead>
                                        <TableHead>Tingkat</TableHead>
                                        <TableHead className="text-right">
                                            Poin
                                        </TableHead>
                                        <TableHead className="text-right">
                                            Tercatat
                                        </TableHead>
                                        <TableHead>Status</TableHead>
                                        <TableHead className="w-24" />
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {kategori.map((k) => (
                                        <TableRow key={k.id}>
                                            <TableCell className="whitespace-normal">
                                                <div className="font-medium">
                                                    {k.nama}
                                                </div>
                                                {k.keterangan && (
                                                    <div className="text-xs text-muted-foreground">
                                                        {k.keterangan}
                                                    </div>
                                                )}
                                            </TableCell>
                                            <TableCell>
                                                <StatusBadge
                                                    status={k.tingkat}
                                                    label={k.tingkat_label}
                                                />
                                            </TableCell>
                                            <TableCell className="text-right tabular-nums">
                                                {k.poin}
                                            </TableCell>
                                            <TableCell className="text-right tabular-nums">
                                                {k.dipakai}×
                                            </TableCell>
                                            <TableCell>
                                                <StatusBadge
                                                    status={
                                                        k.is_active
                                                            ? 'aktif'
                                                            : 'nonaktif'
                                                    }
                                                    label={
                                                        k.is_active
                                                            ? 'Aktif'
                                                            : 'Nonaktif'
                                                    }
                                                />
                                            </TableCell>
                                            <TableCell>
                                                <div className="flex justify-end gap-1">
                                                    <Button
                                                        size="icon"
                                                        variant="ghost"
                                                        aria-label={`Ubah ${k.nama}`}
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
                                                        aksi={endpoint.kategoriPelanggaran.destroy(
                                                            k.id,
                                                        )}
                                                        judul={`Hapus kategori "${k.nama}"?`}
                                                        deskripsi="Kategori yang sudah dipakai tidak bisa dihapus; nonaktifkan saja."
                                                        labelKonfirmasi="Hapus"
                                                        berbahaya
                                                        trigger={
                                                            <Button
                                                                size="icon"
                                                                variant="ghost"
                                                                aria-label={`Hapus ${k.nama}`}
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
                </DaftarApi>
            </div>

            <Dialog
                open={dialog.buka}
                onOpenChange={(buka) => setDialog((d) => ({ ...d, buka }))}
            >
                {dialog.buka && (
                    <DialogKategori
                        key={dialog.data?.id ?? 'baru'}
                        kategori={dialog.data}
                        opsi={opsi}
                        onClose={() => setDialog({ buka: false, data: null })}
                    />
                )}
            </Dialog>
        </>
    );
}
