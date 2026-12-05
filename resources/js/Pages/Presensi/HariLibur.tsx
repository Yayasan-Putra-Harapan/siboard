import { Head } from '@inertiajs/react';
import { Pencil, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import DaftarApi from '@/Components/daftar-api';
import FormField from '@/Components/form-field';
import KonfirmasiAksi from '@/Components/konfirmasi-aksi';
import PageHeader from '@/Components/page-header';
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
import { useForm } from '@/hooks/use-form';
import { endpoint } from '@/lib/endpoint';
import { formatTanggal, hariIni } from '@/lib/format';
import type { Daftar } from '@/types';

type Libur = {
    id: number;
    mulai: string;
    selesai: string;
    jumlah_hari: number;
    keterangan: string;
    kategori: string[];
    kategori_label: string;
    keadaan: 'akan_datang' | 'berlangsung' | 'lewat';
};

const KEADAAN = {
    akan_datang: { label: 'Akan datang', nada: 'info' },
    berlangsung: { label: 'Berlangsung', nada: 'sukses' },
    lewat: { label: 'Sudah lewat', nada: 'netral' },
} as const;

function DialogLibur({
    libur,
    onClose,
}: {
    libur: Libur | null;
    onClose: () => void;
}) {
    // Libur SiBoard selalu untuk siswa asrama (libur pegawai diatur di aplikasi Presensi Pegawai).
    const form = useForm({
        mulai: libur?.mulai ?? hariIni(),
        selesai: libur?.selesai ?? hariIni(),
        keterangan: libur?.keterangan ?? '',
    });

    return (
        <DialogContent className="sm:max-w-lg">
            <DialogHeader>
                <DialogTitle>
                    {libur ? 'Ubah hari libur' : 'Tambah hari libur'}
                </DialogTitle>
                <DialogDescription>
                    Semua sesi presensi siswa asrama pada rentang ini tidak
                    wajib (tidak dihitung alpa). Riwayat yang sudah lewat ikut
                    dihitung ulang.
                </DialogDescription>
            </DialogHeader>
            <form
                className="grid gap-4 sm:grid-cols-2"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.submit(
                        libur
                            ? endpoint.hariLibur.update(libur.id)
                            : endpoint.hariLibur.store(),
                        { onSuccess: onClose },
                    );
                }}
            >
                <FormField
                    label="Mulai"
                    htmlFor="mulai"
                    error={form.errors.mulai}
                >
                    <Input
                        id="mulai"
                        type="date"
                        required
                        value={form.data.mulai}
                        onChange={(e) => {
                            const mulai = e.target.value;
                            form.setData((d) => ({
                                ...d,
                                mulai,
                                selesai: d.selesai < mulai ? mulai : d.selesai,
                            }));
                        }}
                    />
                </FormField>
                <FormField
                    label="Selesai"
                    htmlFor="selesai"
                    error={form.errors.selesai}
                >
                    <Input
                        id="selesai"
                        type="date"
                        required
                        min={form.data.mulai}
                        value={form.data.selesai}
                        onChange={(e) =>
                            form.setData('selesai', e.target.value)
                        }
                    />
                </FormField>
                <FormField
                    label="Keterangan"
                    htmlFor="keterangan"
                    error={form.errors.keterangan}
                    className="sm:col-span-2"
                >
                    <Input
                        id="keterangan"
                        required
                        value={form.data.keterangan}
                        placeholder="mis. Libur semester ganjil, Idul Adha"
                        onChange={(e) =>
                            form.setData('keterangan', e.target.value)
                        }
                    />
                </FormField>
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

export default function HalamanHariLibur({ libur }: { libur: Daftar<Libur> }) {
    const [dialog, setDialog] = useState<{ buka: boolean; data: Libur | null }>(
        {
            buka: false,
            data: null,
        },
    );

    return (
        <>
            <Head title="Hari Libur" />
            <div className="flex flex-col gap-4 rounded-xl border bg-card p-6 text-card-foreground shadow-xs">
                <PageHeader
                    title="Hari Libur Presensi"
                    description="Tanggal tanpa kewajiban presensi siswa asrama, mis. libur semester atau hari raya."
                    actions={
                        <Button
                            onClick={() =>
                                setDialog({ buka: true, data: null })
                            }
                        >
                            <Plus /> Tambah libur
                        </Button>
                    }
                />
                <DaftarApi hasil={libur} kosong="Belum ada hari libur.">
                    {(daftar) => (
                        <div className="overflow-hidden rounded-md border">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Tanggal</TableHead>
                                        <TableHead>Keterangan</TableHead>
                                        <TableHead>Status</TableHead>
                                        <TableHead className="w-24" />
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {daftar.map((l) => (
                                        <TableRow key={l.id}>
                                            <TableCell>
                                                <div className="font-medium tabular-nums">
                                                    {formatTanggal(l.mulai)}
                                                    {l.selesai !== l.mulai &&
                                                        ` – ${formatTanggal(l.selesai)}`}
                                                </div>
                                                <div className="text-xs text-muted-foreground">
                                                    {l.jumlah_hari} hari
                                                </div>
                                            </TableCell>
                                            <TableCell className="whitespace-normal">
                                                {l.keterangan}
                                            </TableCell>
                                            <TableCell>
                                                <StatusBadge
                                                    status={l.keadaan}
                                                    label={
                                                        KEADAAN[l.keadaan].label
                                                    }
                                                    nada={
                                                        KEADAAN[l.keadaan].nada
                                                    }
                                                />
                                            </TableCell>
                                            <TableCell>
                                                <div className="flex justify-end gap-1">
                                                    <Button
                                                        size="icon"
                                                        variant="ghost"
                                                        aria-label={`Ubah ${l.keterangan}`}
                                                        onClick={() =>
                                                            setDialog({
                                                                buka: true,
                                                                data: l,
                                                            })
                                                        }
                                                    >
                                                        <Pencil />
                                                    </Button>
                                                    <KonfirmasiAksi
                                                        aksi={endpoint.hariLibur.destroy(
                                                            l.id,
                                                        )}
                                                        judul={`Hapus libur "${l.keterangan}"?`}
                                                        deskripsi="Sesi pada tanggal itu kembali wajib, termasuk tanggal yang sudah lewat (bisa menjadi alpa)."
                                                        labelKonfirmasi="Hapus"
                                                        berbahaya
                                                        trigger={
                                                            <Button
                                                                size="icon"
                                                                variant="ghost"
                                                                aria-label={`Hapus ${l.keterangan}`}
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
                    <DialogLibur
                        key={dialog.data?.id ?? 'baru'}
                        libur={dialog.data}
                        onClose={() => setDialog({ buka: false, data: null })}
                    />
                )}
            </Dialog>
        </>
    );
}
