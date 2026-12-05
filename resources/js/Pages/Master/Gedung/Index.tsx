import { Map as IkonPeta, MapPinned, Pencil, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import FormField from '@/Components/form-field';
import KonfirmasiAksi from '@/Components/konfirmasi-aksi';
import PageHeader from '@/Components/page-header';
import Pilihan from '@/Components/pilihan';
import StatusBadge from '@/Components/status-badge';
import { Button } from '@/Components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardFooter,
    CardHeader,
    CardTitle,
} from '@/Components/ui/card';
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
import { Textarea } from '@/Components/ui/textarea';
import type { Daftar, Opsi, SumberData } from '@/types';
import DaftarApi from '@/Components/daftar-api';
import { Head, Link } from '@inertiajs/react';
import { useForm } from '@/hooks/use-form';
import { endpoint } from '@/lib/endpoint';
import { rute } from '@/lib/rute';
import { useReferensi } from '@/hooks/use-auth';

type Gedung = {
    id: number;
    kode: string;
    nama: string;
    jenis: string;
    jenis_label: string;
    peruntukan: 'L' | 'P' | null;
    keterangan: string | null;
    is_active: boolean;
    jumlah_titik: number;
    kamar_count: number;
    penghuni_count: number;
    kapasitas: number;
    musyrif: { id: number; name: string }[];
    /** master = bangunan Master Data (kode & nama dikunci), lokal = gedung SiBoard. */
    sumber: SumberData;
    synced_at: string | null;
    terkunci: string[];
    /** true = poligon mengikuti area bangunan di Master Data (baca-saja di SiBoard). */
    area_dari_master: boolean;
};

type OpsiGedung = { jenis: Opsi[]; musyrif: Opsi[] };

const OPSI_PERUNTUKAN: Opsi[] = [
    { value: 'L', label: 'Putra' },
    { value: 'P', label: 'Putri' },
];

function DialogGedung({
    gedung,
    opsi,
    onClose,
}: {
    gedung: Gedung | null;
    opsi: OpsiGedung;
    onClose: () => void;
}) {
    const baru = gedung === null;
    const dariMaster = gedung?.sumber === 'master';
    const terkunci = (kolom: string) =>
        gedung?.terkunci.includes(kolom) ?? false;
    const form = useForm({
        kode: gedung?.kode ?? '',
        nama: gedung?.nama ?? '',
        jenis: gedung?.jenis ?? 'asrama',
        peruntukan: gedung?.peruntukan ?? '',
        keterangan: gedung?.keterangan ?? '',
        is_active: gedung?.is_active ?? true,
        musyrif_ids: gedung?.musyrif.map((m) => m.id) ?? [],
    });

    const asrama = form.data.jenis === 'asrama';

    const simpan = (e: React.FormEvent) => {
        e.preventDefault();
        form.transform((d) => ({
            ...d,
            // Peruntukan & musyrif hanya berlaku untuk gedung asrama.
            peruntukan: asrama ? d.peruntukan : '',
            musyrif_ids: asrama ? d.musyrif_ids : [],
        }));
        form.submit(
            baru ? endpoint.gedung.store() : endpoint.gedung.update(gedung.id),
            { onSuccess: onClose },
        );
    };

    const toggleMusyrif = (id: number, pilih: boolean) =>
        form.setData(
            'musyrif_ids',
            pilih
                ? [...form.data.musyrif_ids, id]
                : form.data.musyrif_ids.filter((m) => m !== id),
        );

    return (
        <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-xl">
            <DialogHeader>
                <DialogTitle>
                    {baru ? 'Tambah gedung' : `Ubah ${gedung.nama}`}
                </DialogTitle>
                <DialogDescription>
                    {dariMaster
                        ? gedung.area_dari_master
                            ? 'Kode, nama, dan area mengikuti bangunan di Master Data. Jenis, peruntukan, dan musyrif diatur di SiBoard.'
                            : 'Kode dan nama mengikuti bangunan di Master Data. Jenis, peruntukan, dan musyrif diatur di SiBoard. Area sebaiknya digambar di Master Data agar dipakai bersama aplikasi lain.'
                        : baru
                          ? 'Gedung lokal untuk bangunan yang tidak tercatat di Master Data (mis. masjid). Bangunan Master Data muncul otomatis setelah sinkronisasi.'
                          : 'Area (poligon) gedung diatur terpisah lewat tombol “Atur area”.'}
                </DialogDescription>
            </DialogHeader>
            <form onSubmit={simpan} className="grid gap-4 sm:grid-cols-2">
                <FormField label="Kode" htmlFor="kode" error={form.errors.kode}>
                    <Input
                        id="kode"
                        value={form.data.kode}
                        onChange={(e) => form.setData('kode', e.target.value)}
                        disabled={terkunci('kode')}
                        required
                    />
                </FormField>
                <FormField
                    label="Jenis"
                    htmlFor="jenis"
                    error={form.errors.jenis}
                >
                    <Pilihan
                        id="jenis"
                        opsi={opsi.jenis}
                        value={form.data.jenis}
                        onChange={(v) => form.setData('jenis', v)}
                    />
                </FormField>
                <FormField
                    label="Nama gedung"
                    htmlFor="nama"
                    error={form.errors.nama}
                    className="sm:col-span-2"
                >
                    <Input
                        id="nama"
                        value={form.data.nama}
                        onChange={(e) => form.setData('nama', e.target.value)}
                        disabled={terkunci('nama')}
                        required
                    />
                </FormField>

                {asrama && (
                    <>
                        <FormField
                            label="Peruntukan"
                            htmlFor="peruntukan"
                            error={form.errors.peruntukan}
                        >
                            <Pilihan
                                id="peruntukan"
                                opsi={OPSI_PERUNTUKAN}
                                value={form.data.peruntukan}
                                onChange={(v) => form.setData('peruntukan', v)}
                                kosongLabel="Campur / tidak dibatasi"
                            />
                        </FormField>
                        <div className="grid gap-2 sm:col-span-2">
                            <Label>Musyrif pembina</Label>
                            {opsi.musyrif.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    Belum ada akun berperan musyrif.
                                </p>
                            ) : (
                                <div className="grid gap-2 sm:grid-cols-2">
                                    {opsi.musyrif.map((m) => {
                                        const id = Number(m.value);
                                        return (
                                            <label
                                                key={m.value}
                                                className="flex items-center gap-2 text-sm"
                                            >
                                                <Checkbox
                                                    checked={form.data.musyrif_ids.includes(
                                                        id,
                                                    )}
                                                    onCheckedChange={(v) =>
                                                        toggleMusyrif(
                                                            id,
                                                            v === true,
                                                        )
                                                    }
                                                />
                                                {m.label}
                                            </label>
                                        );
                                    })}
                                </div>
                            )}
                            <p className="text-xs text-muted-foreground">
                                Musyrif hanya melihat siswa yang menghuni gedung
                                binaannya.
                            </p>
                        </div>
                    </>
                )}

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
                    <Label htmlFor="is_active">Gedung aktif</Label>
                </div>

                <DialogFooter className="sm:col-span-2">
                    <Button type="button" variant="outline" onClick={onClose}>
                        Batal
                    </Button>
                    <Button type="submit" disabled={form.processing}>
                        {form.processing && <Spinner />}
                        Simpan
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    );
}

export default function HalamanGedung({
    gedung,
    opsiMusyrif,
}: {
    gedung: Daftar<Gedung>;
    opsiMusyrif: Opsi[];
}) {
    const daftar = gedung;
    const opsi: OpsiGedung = {
        jenis: useReferensi()?.jenisGedung ?? [],
        musyrif: opsiMusyrif,
    };

    const [dialog, setDialog] = useState<{
        buka: boolean;
        data: Gedung | null;
    }>({
        buka: false,
        data: null,
    });

    return (
        <>
            <Head title="Gedung & Area" />
            <div className="flex flex-1 flex-col gap-6">
                <PageHeader
                    title="Gedung & Area"
                    description="Bangunan dari Master Data (muncul otomatis setelah sinkronisasi) dan gedung lokal, beserta poligon areanya untuk geofencing presensi. Area bangunan yang sudah digambar di Master Data ikut tersinkron."
                    actions={
                        <Button
                            onClick={() =>
                                setDialog({ buka: true, data: null })
                            }
                        >
                            <Plus /> Tambah gedung
                        </Button>
                    }
                />

                <DaftarApi hasil={daftar} kosong="Belum ada gedung.">
                    {(gedung) => (
                        <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                            {gedung.map((g) => (
                                <Card
                                    key={g.id}
                                    className={g.is_active ? '' : 'opacity-60'}
                                >
                                    <CardHeader>
                                        <div className="flex items-start justify-between gap-2">
                                            <div>
                                                <CardTitle className="text-base">
                                                    {g.nama}
                                                </CardTitle>
                                                <CardDescription>
                                                    {g.kode} · {g.jenis_label}
                                                    {g.peruntukan &&
                                                        ` ${g.peruntukan === 'L' ? 'Putra' : 'Putri'}`}
                                                </CardDescription>
                                            </div>
                                            <div className="flex shrink-0 flex-col items-end gap-1">
                                                {g.sumber === 'master' ? (
                                                    <StatusBadge
                                                        status="info"
                                                        nada="info"
                                                        label="Master Data"
                                                    />
                                                ) : (
                                                    <StatusBadge
                                                        status="lokal"
                                                        label="Lokal"
                                                    />
                                                )}
                                                {!g.is_active && (
                                                    <StatusBadge
                                                        status="nonaktif"
                                                        label="Nonaktif"
                                                    />
                                                )}
                                            </div>
                                        </div>
                                    </CardHeader>
                                    <CardContent className="space-y-2 text-sm">
                                        <div className="flex items-center justify-between">
                                            <span className="text-muted-foreground">
                                                Area presensi
                                            </span>
                                            {g.jumlah_titik >= 3 ? (
                                                <StatusBadge
                                                    status="selesai"
                                                    label={
                                                        g.area_dari_master
                                                            ? `${g.jumlah_titik} titik · Master Data`
                                                            : `${g.jumlah_titik} titik`
                                                    }
                                                />
                                            ) : (
                                                <StatusBadge
                                                    status="belum"
                                                    label="Belum diatur"
                                                />
                                            )}
                                        </div>
                                        {g.jenis === 'asrama' && (
                                            <>
                                                <div className="flex items-center justify-between">
                                                    <span className="text-muted-foreground">
                                                        Kamar
                                                    </span>
                                                    <span>
                                                        {g.kamar_count} kamar ·{' '}
                                                        {g.penghuni_count}/
                                                        {g.kapasitas} terisi
                                                    </span>
                                                </div>
                                                <div className="flex items-start justify-between gap-4">
                                                    <span className="text-muted-foreground">
                                                        Musyrif
                                                    </span>
                                                    <span className="text-right">
                                                        {g.musyrif.length > 0
                                                            ? g.musyrif
                                                                  .map(
                                                                      (m) =>
                                                                          m.name,
                                                                  )
                                                                  .join(', ')
                                                            : '-'}
                                                    </span>
                                                </div>
                                            </>
                                        )}
                                        {g.keterangan && (
                                            <p className="text-xs text-muted-foreground">
                                                {g.keterangan}
                                            </p>
                                        )}
                                    </CardContent>
                                    <CardFooter className="gap-2">
                                        <Button asChild size="sm">
                                            <Link href={rute.areaGedung(g.id)}>
                                                {g.area_dari_master ? (
                                                    <>
                                                        <IkonPeta /> Lihat area
                                                    </>
                                                ) : (
                                                    <>
                                                        <MapPinned /> Atur area
                                                    </>
                                                )}
                                            </Link>
                                        </Button>
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            onClick={() =>
                                                setDialog({
                                                    buka: true,
                                                    data: g,
                                                })
                                            }
                                        >
                                            <Pencil /> Ubah
                                        </Button>
                                        {/* Gedung Master Data dihapus di Master Data, bukan di sini. */}
                                        {g.sumber === 'lokal' && (
                                            <KonfirmasiAksi
                                                aksi={endpoint.gedung.destroy(
                                                    g.id,
                                                )}
                                                judul={`Hapus ${g.nama}?`}
                                                deskripsi="Gedung yang masih memiliki kamar tidak bisa dihapus."
                                                labelKonfirmasi="Hapus"
                                                berbahaya
                                                trigger={
                                                    <Button
                                                        size="sm"
                                                        variant="ghost"
                                                        className="ml-auto"
                                                        aria-label={`Hapus ${g.nama}`}
                                                    >
                                                        <Trash2 />
                                                    </Button>
                                                }
                                            />
                                        )}
                                    </CardFooter>
                                </Card>
                            ))}
                        </div>
                    )}
                </DaftarApi>
            </div>

            <Dialog
                open={dialog.buka}
                onOpenChange={(buka) => setDialog((d) => ({ ...d, buka }))}
            >
                {dialog.buka && (
                    <DialogGedung
                        key={dialog.data?.id ?? 'baru'}
                        gedung={dialog.data}
                        opsi={opsi}
                        onClose={() => setDialog({ buka: false, data: null })}
                    />
                )}
            </Dialog>
        </>
    );
}
