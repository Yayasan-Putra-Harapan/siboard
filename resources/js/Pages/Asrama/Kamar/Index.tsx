import { Pencil, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import FormField from '@/Components/form-field';
import KonfirmasiAksi from '@/Components/konfirmasi-aksi';
import Kosong from '@/Components/kosong';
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
import { Textarea } from '@/Components/ui/textarea';
import { useFilter } from '@/hooks/use-filter';
import { cn } from '@/lib/utils';
import type { Daftar, Opsi } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { useForm } from '@/hooks/use-form';
import { useAkun } from '@/hooks/use-auth';
import { endpoint } from '@/lib/endpoint';
import { rute } from '@/lib/rute';

type Kamar = {
    id: number;
    gedung_id: number;
    gedung: {
        id: number;
        kode: string;
        nama: string;
        peruntukan: 'L' | 'P' | null;
    };
    nama: string;
    lantai: number | null;
    kapasitas: number;
    keterangan: string | null;
    is_active: boolean;
    terisi: number;
    penghuni: string[];
};

type Gedung = {
    id: number;
    nama: string;
    peruntukan: 'L' | 'P' | null;
    kamar: Kamar[];
};

/**
 * API mengirim daftar kamar (datar); dikelompokkan per gedung asrama yang terlihat, termasuk
 * gedung yang belum punya kamar agar kamar pertamanya bisa ditambahkan.
 */
function kelompokkan(
    opsiGedung: Opsi[],
    kamar: Kamar[],
    filter: string,
): Gedung[] {
    return opsiGedung
        .filter((o) => filter === '' || o.value === filter)
        .map((o) => {
            const milik = kamar.filter((k) => String(k.gedung_id) === o.value);

            return {
                id: Number(o.value),
                nama: o.label,
                peruntukan: milik[0]?.gedung.peruntukan ?? null,
                kamar: milik,
            };
        });
}

function DialogKamar({
    kamar,
    gedungId,
    opsiGedung,
    onClose,
}: {
    kamar: Kamar | null;
    gedungId: number | null;
    opsiGedung: Opsi[];
    onClose: () => void;
}) {
    const baru = kamar === null;
    const form = useForm({
        gedung_id: String(kamar?.gedung_id ?? gedungId ?? ''),
        nama: kamar?.nama ?? '',
        lantai: kamar?.lantai?.toString() ?? '',
        kapasitas: kamar?.kapasitas.toString() ?? '4',
        keterangan: kamar?.keterangan ?? '',
        is_active: kamar?.is_active ?? true,
    });

    const simpan = (e: React.FormEvent) => {
        e.preventDefault();
        form.submit(
            baru ? endpoint.kamar.store() : endpoint.kamar.update(kamar.id),
            {
                onSuccess: onClose,
            },
        );
    };

    return (
        <DialogContent>
            <DialogHeader>
                <DialogTitle>
                    {baru ? 'Tambah kamar' : `Ubah kamar ${kamar.nama}`}
                </DialogTitle>
                <DialogDescription>
                    Kapasitas tidak boleh kurang dari jumlah penghuni saat ini.
                </DialogDescription>
            </DialogHeader>
            <form onSubmit={simpan} className="grid gap-4 sm:grid-cols-2">
                <FormField
                    label="Gedung"
                    htmlFor="gedung_id"
                    error={form.errors.gedung_id}
                    className="sm:col-span-2"
                >
                    <Pilihan
                        id="gedung_id"
                        opsi={opsiGedung}
                        value={form.data.gedung_id}
                        onChange={(v) => form.setData('gedung_id', v)}
                    />
                </FormField>
                <FormField
                    label="Nama / nomor kamar"
                    htmlFor="nama"
                    error={form.errors.nama}
                >
                    <Input
                        id="nama"
                        value={form.data.nama}
                        onChange={(e) => form.setData('nama', e.target.value)}
                        required
                    />
                </FormField>
                <FormField
                    label="Lantai"
                    htmlFor="lantai"
                    error={form.errors.lantai}
                >
                    <Input
                        id="lantai"
                        type="number"
                        min={0}
                        value={form.data.lantai}
                        onChange={(e) => form.setData('lantai', e.target.value)}
                    />
                </FormField>
                <FormField
                    label="Kapasitas (orang)"
                    htmlFor="kapasitas"
                    error={form.errors.kapasitas}
                >
                    <Input
                        id="kapasitas"
                        type="number"
                        min={1}
                        value={form.data.kapasitas}
                        onChange={(e) =>
                            form.setData('kapasitas', e.target.value)
                        }
                        required
                    />
                </FormField>
                <div className="flex items-center gap-3 self-end pb-2">
                    <Switch
                        id="is_active"
                        checked={form.data.is_active}
                        onCheckedChange={(v) => form.setData('is_active', v)}
                    />
                    <Label htmlFor="is_active">Kamar aktif</Label>
                </div>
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

export default function HalamanKamar({
    kamar,
    opsiGedung,
}: {
    kamar: Daftar<Kamar>;
    opsiGedung: Opsi[];
}) {
    const { can } = useAkun();
    const { filter, terapkan } = useFilter({ gedung: '' });
    const gedung = kelompokkan(opsiGedung, kamar.data, filter.gedung);
    const [dialog, setDialog] = useState<{
        buka: boolean;
        kamar: Kamar | null;
        gedungId: number | null;
    }>({
        buka: false,
        kamar: null,
        gedungId: null,
    });

    return (
        <>
            <Head title="Kamar & Penghuni" />
            <div className="flex flex-1 flex-col gap-6">
                <PageHeader
                    title="Kamar & Penghuni"
                    description="Keterisian kamar asrama. Klik kamar untuk menempatkan, memindahkan, atau mengeluarkan penghuni."
                    actions={
                        opsiGedung.length > 1 && (
                            <Pilihan
                                className="sm:w-56"
                                opsi={opsiGedung}
                                value={filter.gedung}
                                onChange={(g) => terapkan({ gedung: g })}
                                kosongLabel="Semua gedung asrama"
                            />
                        )
                    }
                />

                {gedung.length === 0 && (
                    <Kosong>
                        Belum ada gedung asrama
                        {can.kelolaAsrama
                            ? '. Tambahkan di menu Gedung & Area.'
                            : ' yang Anda bina.'}
                    </Kosong>
                )}

                {gedung.length > 0 &&
                    gedung.map((g) => {
                        const kapasitas = g.kamar.reduce(
                            (n, k) => n + (k.is_active ? k.kapasitas : 0),
                            0,
                        );
                        const terisi = g.kamar.reduce(
                            (n, k) => n + k.terisi,
                            0,
                        );

                        return (
                            <section key={g.id} className="space-y-3">
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <div>
                                        <h2 className="font-semibold">
                                            {g.nama}
                                            {g.peruntukan && (
                                                <span className="ml-2 text-sm font-normal text-muted-foreground">
                                                    (
                                                    {g.peruntukan === 'L'
                                                        ? 'putra'
                                                        : 'putri'}
                                                    )
                                                </span>
                                            )}
                                        </h2>
                                        <p className="text-sm text-muted-foreground">
                                            {g.kamar.length} kamar · {terisi}/
                                            {kapasitas} tempat terisi
                                        </p>
                                    </div>
                                    {can.kelolaAsrama && (
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            onClick={() =>
                                                setDialog({
                                                    buka: true,
                                                    kamar: null,
                                                    gedungId: g.id,
                                                })
                                            }
                                        >
                                            <Plus /> Tambah kamar
                                        </Button>
                                    )}
                                </div>

                                {g.kamar.length === 0 ? (
                                    <Kosong>
                                        Belum ada kamar di gedung ini.
                                    </Kosong>
                                ) : (
                                    <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                                        {g.kamar.map((k) => {
                                            const persen = Math.min(
                                                100,
                                                Math.round(
                                                    (k.terisi / k.kapasitas) *
                                                        100,
                                                ),
                                            );
                                            const penuh =
                                                k.terisi >= k.kapasitas;

                                            return (
                                                <div
                                                    key={k.id}
                                                    className={cn(
                                                        'flex flex-col gap-3 rounded-lg border p-4',
                                                        !k.is_active &&
                                                            'opacity-60',
                                                    )}
                                                >
                                                    <div className="flex items-start justify-between gap-2">
                                                        <Link
                                                            href={rute.detailKamar(
                                                                k.id,
                                                            )}
                                                            className="font-medium hover:underline"
                                                        >
                                                            Kamar {k.nama}
                                                        </Link>
                                                        {!k.is_active ? (
                                                            <StatusBadge
                                                                status="nonaktif"
                                                                label="Nonaktif"
                                                            />
                                                        ) : penuh ? (
                                                            <StatusBadge
                                                                status="penuh"
                                                                nada="peringatan"
                                                                label="Penuh"
                                                            />
                                                        ) : (
                                                            <StatusBadge
                                                                status="sisa"
                                                                nada="sukses"
                                                                label={`Sisa ${k.kapasitas - k.terisi}`}
                                                            />
                                                        )}
                                                    </div>
                                                    <div>
                                                        <div className="mb-1 flex justify-between text-xs text-muted-foreground">
                                                            <span>
                                                                {k.lantai !==
                                                                null
                                                                    ? `Lantai ${k.lantai}`
                                                                    : '-'}
                                                            </span>
                                                            <span>
                                                                {k.terisi}/
                                                                {k.kapasitas}
                                                            </span>
                                                        </div>
                                                        <div className="h-2 overflow-hidden rounded-full bg-muted">
                                                            <div
                                                                className={cn(
                                                                    'h-full rounded-full',
                                                                    penuh
                                                                        ? 'bg-amber-500'
                                                                        : 'bg-emerald-500',
                                                                )}
                                                                style={{
                                                                    width: `${persen}%`,
                                                                }}
                                                            />
                                                        </div>
                                                    </div>
                                                    <p className="line-clamp-2 text-xs text-muted-foreground">
                                                        {k.penghuni.length > 0
                                                            ? k.penghuni.join(
                                                                  ', ',
                                                              )
                                                            : 'Kosong'}
                                                    </p>
                                                    <div className="mt-auto flex gap-1">
                                                        <Button
                                                            asChild
                                                            size="sm"
                                                            variant="outline"
                                                            className="flex-1"
                                                        >
                                                            <Link
                                                                href={rute.detailKamar(
                                                                    k.id,
                                                                )}
                                                            >
                                                                Kelola penghuni
                                                            </Link>
                                                        </Button>
                                                        {can.kelolaAsrama && (
                                                            <>
                                                                <Button
                                                                    size="icon"
                                                                    variant="ghost"
                                                                    aria-label={`Ubah kamar ${k.nama}`}
                                                                    onClick={() =>
                                                                        setDialog(
                                                                            {
                                                                                buka: true,
                                                                                kamar: k,
                                                                                gedungId:
                                                                                    g.id,
                                                                            },
                                                                        )
                                                                    }
                                                                >
                                                                    <Pencil />
                                                                </Button>
                                                                <KonfirmasiAksi
                                                                    aksi={endpoint.kamar.destroy(
                                                                        k.id,
                                                                    )}
                                                                    judul={`Hapus kamar ${k.nama}?`}
                                                                    deskripsi="Kamar yang pernah dihuni tidak bisa dihapus; nonaktifkan saja."
                                                                    labelKonfirmasi="Hapus"
                                                                    berbahaya
                                                                    trigger={
                                                                        <Button
                                                                            size="icon"
                                                                            variant="ghost"
                                                                            aria-label={`Hapus kamar ${k.nama}`}
                                                                        >
                                                                            <Trash2 />
                                                                        </Button>
                                                                    }
                                                                />
                                                            </>
                                                        )}
                                                    </div>
                                                </div>
                                            );
                                        })}
                                    </div>
                                )}
                            </section>
                        );
                    })}
            </div>

            <Dialog
                open={dialog.buka}
                onOpenChange={(buka) => setDialog((d) => ({ ...d, buka }))}
            >
                {dialog.buka && (
                    <DialogKamar
                        key={dialog.kamar?.id ?? `baru-${dialog.gedungId}`}
                        kamar={dialog.kamar}
                        gedungId={dialog.gedungId}
                        opsiGedung={opsiGedung}
                        onClose={() =>
                            setDialog({
                                buka: false,
                                kamar: null,
                                gedungId: null,
                            })
                        }
                    />
                )}
            </Dialog>
        </>
    );
}
