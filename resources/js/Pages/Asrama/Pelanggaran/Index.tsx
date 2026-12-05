import { Plus } from 'lucide-react';
import { useState } from 'react';
import CariOpsi from '@/Components/cari-opsi';
import FormField from '@/Components/form-field';
import KotakCari from '@/Components/kotak-cari';
import PageHeader from '@/Components/page-header';
import DaftarApi from '@/Components/daftar-api';
import Pilihan from '@/Components/pilihan';
import StatusBadge from '@/Components/status-badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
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
import { formatTanggal, hariIni } from '@/lib/format';
import type { Opsi, Paginated, RingkasSiswa } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
import { useForm } from '@/hooks/use-form';
import { endpoint } from '@/lib/endpoint';
import { rute } from '@/lib/rute';
import { useReferensi } from '@/hooks/use-auth';

export type Pelanggaran = {
    id: number;
    siswa: RingkasSiswa;
    kategori: string;
    tingkat: string;
    tingkat_label: string;
    tanggal: string;
    poin: number;
    deskripsi: string | null;
    status_pembinaan: string;
    status_pembinaan_label: string;
    dicatat_oleh: string;
};

type Filter = {
    q: string;
    tingkat: string;
    status: string;
    dari: string;
    sampai: string;
};

type PoinSiswa = {
    id: number;
    name: string;
    nomor_induk: string | null;
    total_poin: number;
};

type OpsiPelanggaran = {
    siswa: Opsi[];
    kategori: Opsi[];
    tingkat: Opsi[];
    status: Opsi[];
};

function DialogCatat({
    opsi,
    awal,
    onClose,
}: {
    opsi: OpsiPelanggaran;
    /** Isian awal, mis. dari tombol "Catat pelanggaran" di rekap presensi. */
    awal?: { siswa_id: string; deskripsi: string };
    onClose: () => void;
}) {
    const form = useForm({
        siswa_id: awal?.siswa_id ?? '',
        kategori_pelanggaran_id: '',
        tanggal: hariIni(),
        deskripsi: awal?.deskripsi ?? '',
    });

    return (
        <DialogContent className="sm:max-w-xl">
            <DialogHeader>
                <DialogTitle>Catat pelanggaran</DialogTitle>
                <DialogDescription>
                    Poin diambil dari kategori saat ini dan tidak berubah meski
                    kategori diubah kemudian.
                </DialogDescription>
            </DialogHeader>
            <form
                className="grid gap-4"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.submit(endpoint.pelanggaran.store(), {
                        onSuccess: onClose,
                    });
                }}
            >
                <FormField label="Siswa" error={form.errors.siswa_id}>
                    <CariOpsi
                        opsi={opsi.siswa}
                        value={form.data.siswa_id}
                        onChange={(v) => form.setData('siswa_id', v)}
                        placeholder="Pilih siswa…"
                    />
                </FormField>
                <FormField
                    label="Pelanggaran"
                    error={form.errors.kategori_pelanggaran_id}
                >
                    <CariOpsi
                        opsi={opsi.kategori}
                        value={form.data.kategori_pelanggaran_id}
                        onChange={(v) =>
                            form.setData('kategori_pelanggaran_id', v)
                        }
                        placeholder="Pilih kategori pelanggaran…"
                    />
                </FormField>
                <FormField
                    label="Tanggal kejadian"
                    htmlFor="tanggal"
                    error={form.errors.tanggal}
                >
                    <Input
                        id="tanggal"
                        type="date"
                        max={hariIni()}
                        value={form.data.tanggal}
                        onChange={(e) =>
                            form.setData('tanggal', e.target.value)
                        }
                        required
                    />
                </FormField>
                <FormField
                    label="Kronologi / keterangan"
                    htmlFor="deskripsi"
                    error={form.errors.deskripsi}
                >
                    <Textarea
                        id="deskripsi"
                        value={form.data.deskripsi}
                        onChange={(e) =>
                            form.setData('deskripsi', e.target.value)
                        }
                    />
                </FormField>
                <DialogFooter>
                    <Button type="button" variant="outline" onClick={onClose}>
                        Batal
                    </Button>
                    <Button
                        type="submit"
                        disabled={
                            form.processing ||
                            !form.data.siswa_id ||
                            !form.data.kategori_pelanggaran_id
                        }
                    >
                        {form.processing && <Spinner />} Simpan
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    );
}

export default function HalamanPelanggaran({
    pelanggaran,
    poinTertinggi,
    opsiSiswa,
    opsiKategori,
}: {
    pelanggaran: Paginated<Pelanggaran>;
    poinTertinggi: PoinSiswa[];
    opsiSiswa: Opsi[];
    opsiKategori: Opsi[];
}) {
    // ?catat={siswa_id}&deskripsi=... (dari rekap presensi) langsung membuka form terisi.
    const query = new URLSearchParams(usePage().url.split('?')[1] ?? '');
    const awal = query.get('catat')
        ? {
              siswa_id: query.get('catat') ?? '',
              deskripsi: query.get('deskripsi') ?? '',
          }
        : undefined;
    const [buka, setBuka] = useState(awal !== undefined);
    const { filter, terapkan, keHalaman } = useFilter<Filter>({
        q: '',
        tingkat: '',
        status: '',
        dari: '',
        sampai: '',
    });
    const daftar = pelanggaran;
    const referensi = useReferensi();
    const opsi: OpsiPelanggaran = {
        siswa: opsiSiswa,
        kategori: opsiKategori,
        tingkat: referensi?.tingkatPelanggaran ?? [],
        status: referensi?.statusPembinaan ?? [],
    };

    return (
        <>
            <Head title="Pelanggaran" />
            <div className="flex flex-1 flex-col gap-6">
                <PageHeader
                    title="Pelanggaran & Pembinaan"
                    description="Catatan pelanggaran tata tertib asrama beserta tindak lanjut pembinaannya."
                    actions={
                        <Button onClick={() => setBuka(true)}>
                            <Plus /> Catat pelanggaran
                        </Button>
                    }
                />

                <div className="grid gap-4 xl:grid-cols-[1fr_280px]">
                    <div className="flex min-w-0 flex-col gap-4">
                        <div className="flex flex-col flex-wrap gap-2 sm:flex-row sm:items-end">
                            <KotakCari
                                nilai={filter.q}
                                onCari={(q) => terapkan({ q })}
                                placeholder="Cari nama / NIS…"
                            />
                            <Pilihan
                                className="sm:w-40"
                                opsi={opsi.tingkat}
                                value={filter.tingkat}
                                onChange={(tingkat) => terapkan({ tingkat })}
                                kosongLabel="Semua tingkat"
                            />
                            <Pilihan
                                className="sm:w-48"
                                opsi={opsi.status}
                                value={filter.status}
                                onChange={(status) => terapkan({ status })}
                                kosongLabel="Semua status pembinaan"
                            />
                            <div className="flex items-center gap-2">
                                <Label
                                    htmlFor="dari"
                                    className="text-xs text-muted-foreground"
                                >
                                    Dari
                                </Label>
                                <Input
                                    id="dari"
                                    type="date"
                                    className="w-auto"
                                    value={filter.dari}
                                    onChange={(e) =>
                                        terapkan({ dari: e.target.value })
                                    }
                                />
                                <Label
                                    htmlFor="sampai"
                                    className="text-xs text-muted-foreground"
                                >
                                    s.d.
                                </Label>
                                <Input
                                    id="sampai"
                                    type="date"
                                    className="w-auto"
                                    value={filter.sampai}
                                    onChange={(e) =>
                                        terapkan({ sampai: e.target.value })
                                    }
                                />
                            </div>
                        </div>

                        <DaftarApi
                            hasil={daftar}
                            kosong="Tidak ada catatan pelanggaran yang cocok."
                            onHalaman={keHalaman}
                        >
                            {(data) => (
                                <div className="overflow-hidden rounded-md border">
                                    <Table>
                                        <TableHeader>
                                            <TableRow>
                                                <TableHead>Tanggal</TableHead>
                                                <TableHead>Siswa</TableHead>
                                                <TableHead>
                                                    Pelanggaran
                                                </TableHead>
                                                <TableHead className="text-right">
                                                    Poin
                                                </TableHead>
                                                <TableHead>Pembinaan</TableHead>
                                            </TableRow>
                                        </TableHeader>
                                        <TableBody>
                                            {data.map((p) => (
                                                <TableRow key={p.id}>
                                                    <TableCell>
                                                        {formatTanggal(
                                                            p.tanggal,
                                                        )}
                                                    </TableCell>
                                                    <TableCell>
                                                        <Link
                                                            href={rute.profilSiswa(
                                                                p.siswa.id,
                                                            )}
                                                            className="font-medium hover:underline"
                                                        >
                                                            {p.siswa.name}
                                                        </Link>
                                                        <div className="text-xs text-muted-foreground">
                                                            {p.siswa.kamar ??
                                                                '-'}
                                                        </div>
                                                    </TableCell>
                                                    <TableCell className="max-w-72 whitespace-normal">
                                                        <Link
                                                            href={rute.detailPelanggaran(
                                                                p.id,
                                                            )}
                                                            className="hover:underline"
                                                        >
                                                            {p.kategori}
                                                        </Link>
                                                        <div className="mt-1">
                                                            <StatusBadge
                                                                status={
                                                                    p.tingkat
                                                                }
                                                                label={
                                                                    p.tingkat_label
                                                                }
                                                            />
                                                        </div>
                                                    </TableCell>
                                                    <TableCell className="text-right font-medium tabular-nums">
                                                        +{p.poin}
                                                    </TableCell>
                                                    <TableCell>
                                                        <Link
                                                            href={rute.detailPelanggaran(
                                                                p.id,
                                                            )}
                                                        >
                                                            <StatusBadge
                                                                status={
                                                                    p.status_pembinaan
                                                                }
                                                                label={
                                                                    p.status_pembinaan_label
                                                                }
                                                            />
                                                        </Link>
                                                    </TableCell>
                                                </TableRow>
                                            ))}
                                        </TableBody>
                                    </Table>
                                </div>
                            )}
                        </DaftarApi>
                    </div>

                    <Card className="h-fit">
                        <CardHeader>
                            <CardTitle className="text-base">
                                Poin tertinggi
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            {poinTertinggi.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    Belum ada.
                                </p>
                            ) : (
                                <ol className="space-y-2 text-sm">
                                    {poinTertinggi.map((s, i) => (
                                        <li
                                            key={s.id}
                                            className="flex items-center justify-between gap-2"
                                        >
                                            <Link
                                                href={rute.profilSiswa(s.id)}
                                                className="truncate hover:underline"
                                            >
                                                {i + 1}. {s.name}
                                            </Link>
                                            <span className="font-medium tabular-nums">
                                                {s.total_poin}
                                            </span>
                                        </li>
                                    ))}
                                </ol>
                            )}
                        </CardContent>
                    </Card>
                </div>
            </div>

            <Dialog open={buka} onOpenChange={setBuka}>
                {buka && (
                    <DialogCatat
                        opsi={opsi}
                        awal={awal}
                        onClose={() => setBuka(false)}
                    />
                )}
            </Dialog>
        </>
    );
}
