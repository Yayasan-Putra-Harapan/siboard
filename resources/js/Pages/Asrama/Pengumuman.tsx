import { Head } from '@inertiajs/react';
import { Pencil, Pin, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import FormField from '@/Components/form-field';
import KonfirmasiAksi from '@/Components/konfirmasi-aksi';
import PageHeader from '@/Components/page-header';
import DaftarApi from '@/Components/daftar-api';
import StatusBadge from '@/Components/status-badge';
import { Button } from '@/Components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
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
import { formatWaktu } from '@/lib/format';
import type { Opsi, Paginated } from '@/types';
import { useForm } from '@/hooks/use-form';
import { endpoint } from '@/lib/endpoint';
import { useReferensi } from '@/hooks/use-auth';
import { useFilter } from '@/hooks/use-filter';

type Pengumuman = {
    id: number;
    judul: string;
    isi: string;
    target_role: string[];
    disematkan: boolean;
    terbit_at: string | null;
    penulis: string;
};

type OpsiPengumuman = { role: Opsi[] };

function DialogPengumuman({
    pengumuman,
    opsi,
    onClose,
}: {
    pengumuman: Pengumuman | null;
    opsi: OpsiPengumuman;
    onClose: () => void;
}) {
    const baru = pengumuman === null;
    const form = useForm({
        judul: pengumuman?.judul ?? '',
        isi: pengumuman?.isi ?? '',
        target_role: pengumuman?.target_role ?? [],
        disematkan: pengumuman?.disematkan ?? false,
        terbitkan: pengumuman ? pengumuman.terbit_at !== null : true,
    });

    const toggleRole = (role: string, pilih: boolean) =>
        form.setData(
            'target_role',
            pilih
                ? [...form.data.target_role, role]
                : form.data.target_role.filter((r) => r !== role),
        );

    return (
        <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-xl">
            <DialogHeader>
                <DialogTitle>
                    {baru ? 'Buat pengumuman' : 'Ubah pengumuman'}
                </DialogTitle>
                <DialogDescription>
                    Pengumuman tampil di dasbor penerima.
                </DialogDescription>
            </DialogHeader>
            <form
                className="grid gap-4"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.submit(
                        baru
                            ? endpoint.pengumuman.store()
                            : endpoint.pengumuman.update(pengumuman.id),
                        {
                            onSuccess: onClose,
                        },
                    );
                }}
            >
                <FormField
                    label="Judul"
                    htmlFor="judul"
                    error={form.errors.judul}
                >
                    <Input
                        id="judul"
                        value={form.data.judul}
                        onChange={(e) => form.setData('judul', e.target.value)}
                        required
                    />
                </FormField>
                <FormField label="Isi" htmlFor="isi" error={form.errors.isi}>
                    <Textarea
                        id="isi"
                        className="min-h-32"
                        value={form.data.isi}
                        onChange={(e) => form.setData('isi', e.target.value)}
                        required
                    />
                </FormField>
                <FormField
                    label="Penerima"
                    error={form.errors.target_role}
                    hint="Tidak memilih apa pun = semua pengguna."
                >
                    <div className="grid gap-2 sm:grid-cols-2">
                        {opsi.role.map((r) => (
                            <label
                                key={r.value}
                                className="flex items-center gap-2 text-sm"
                            >
                                <Checkbox
                                    checked={form.data.target_role.includes(
                                        r.value,
                                    )}
                                    onCheckedChange={(v) =>
                                        toggleRole(r.value, v === true)
                                    }
                                />
                                {r.label}
                            </label>
                        ))}
                    </div>
                </FormField>
                <div className="flex flex-wrap gap-6">
                    <div className="flex items-center gap-3">
                        <Switch
                            id="terbitkan"
                            checked={form.data.terbitkan}
                            onCheckedChange={(v) =>
                                form.setData('terbitkan', v)
                            }
                        />
                        <Label htmlFor="terbitkan">Terbitkan</Label>
                    </div>
                    <div className="flex items-center gap-3">
                        <Switch
                            id="disematkan"
                            checked={form.data.disematkan}
                            onCheckedChange={(v) =>
                                form.setData('disematkan', v)
                            }
                        />
                        <Label htmlFor="disematkan">Sematkan di atas</Label>
                    </div>
                </div>
                <DialogFooter>
                    <Button type="button" variant="outline" onClick={onClose}>
                        Batal
                    </Button>
                    <Button type="submit" disabled={form.processing}>
                        {form.processing && <Spinner />}{' '}
                        {form.data.terbitkan
                            ? 'Simpan & terbitkan'
                            : 'Simpan sebagai draf'}
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    );
}

export default function HalamanPengumuman({
    pengumuman,
}: {
    pengumuman: Paginated<Pengumuman>;
}) {
    const { keHalaman } = useFilter({});
    const daftar = pengumuman;
    const opsi: OpsiPengumuman = { role: useReferensi()?.role ?? [] };
    const [dialog, setDialog] = useState<{
        buka: boolean;
        data: Pengumuman | null;
    }>({ buka: false, data: null });
    const labelRole = (v: string) =>
        opsi.role.find((r) => r.value === v)?.label ?? v;

    return (
        <>
            <Head title="Pengumuman" />
            <div className="flex flex-1 flex-col gap-6">
                <PageHeader
                    title="Pengumuman"
                    description="Informasi untuk penghuni dan petugas asrama."
                    actions={
                        <Button
                            onClick={() =>
                                setDialog({ buka: true, data: null })
                            }
                        >
                            <Plus /> Buat pengumuman
                        </Button>
                    }
                />

                <DaftarApi
                    hasil={daftar}
                    kosong="Belum ada pengumuman."
                    onHalaman={keHalaman}
                >
                    {(data) => (
                        <div className="grid gap-3 lg:grid-cols-2">
                            {data.map((p) => (
                                <Card key={p.id}>
                                    <CardHeader className="pb-2">
                                        <div className="flex items-start justify-between gap-2">
                                            <CardTitle className="flex items-center gap-2 text-base">
                                                {p.disematkan && (
                                                    <Pin className="size-4 text-amber-600" />
                                                )}
                                                {p.judul}
                                            </CardTitle>
                                            <div className="flex shrink-0 gap-1">
                                                <Button
                                                    size="icon"
                                                    variant="ghost"
                                                    aria-label="Ubah"
                                                    onClick={() =>
                                                        setDialog({
                                                            buka: true,
                                                            data: p,
                                                        })
                                                    }
                                                >
                                                    <Pencil />
                                                </Button>
                                                <KonfirmasiAksi
                                                    aksi={endpoint.pengumuman.destroy(
                                                        p.id,
                                                    )}
                                                    judul={`Hapus pengumuman "${p.judul}"?`}
                                                    labelKonfirmasi="Hapus"
                                                    berbahaya
                                                    trigger={
                                                        <Button
                                                            size="icon"
                                                            variant="ghost"
                                                            aria-label="Hapus"
                                                        >
                                                            <Trash2 />
                                                        </Button>
                                                    }
                                                />
                                            </div>
                                        </div>
                                        <CardDescription className="flex flex-wrap items-center gap-2">
                                            {p.terbit_at ? (
                                                <span>
                                                    Terbit{' '}
                                                    {formatWaktu(p.terbit_at)} ·{' '}
                                                    {p.penulis}
                                                </span>
                                            ) : (
                                                <StatusBadge
                                                    status="draf"
                                                    nada="peringatan"
                                                    label="Draf"
                                                />
                                            )}
                                        </CardDescription>
                                    </CardHeader>
                                    <CardContent className="space-y-3">
                                        <p className="line-clamp-4 text-sm whitespace-pre-line">
                                            {p.isi}
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            Untuk:{' '}
                                            {p.target_role.length === 0
                                                ? 'semua pengguna'
                                                : p.target_role
                                                      .map(labelRole)
                                                      .join(', ')}
                                        </p>
                                    </CardContent>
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
                    <DialogPengumuman
                        key={dialog.data?.id ?? 'baru'}
                        pengumuman={dialog.data}
                        opsi={opsi}
                        onClose={() => setDialog({ buka: false, data: null })}
                    />
                )}
            </Dialog>
        </>
    );
}
