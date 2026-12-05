import { ArrowLeft, Trash2 } from 'lucide-react';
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
    CardHeader,
    CardTitle,
} from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Spinner } from '@/Components/ui/spinner';
import { Textarea } from '@/Components/ui/textarea';
import { formatTanggal, hariIni } from '@/lib/format';
import type { Opsi } from '@/types';
import type { Pelanggaran } from './Index';
import { Head, Link } from '@inertiajs/react';
import { useForm } from '@/hooks/use-form';
import { useAkun, useReferensi } from '@/hooks/use-auth';
import { endpoint } from '@/lib/endpoint';
import { rute } from '@/lib/rute';

type Props = {
    pelanggaran: Pelanggaran & {
        pembinaan: {
            id: number;
            tanggal: string;
            tindakan: string;
            catatan: string | null;
            ditangani_oleh: string;
        }[];
    };
    totalPoinSiswa: number;
    bolehMembina: boolean;
    opsi: { status: Opsi[] };
};

function FormPembinaan({
    pelanggaran,
    opsi,
}: {
    pelanggaran: Props['pelanggaran'];
    opsi: Opsi[];
}) {
    const form = useForm({
        tanggal: hariIni(),
        tindakan: '',
        catatan: '',
        status_pembinaan:
            pelanggaran.status_pembinaan === 'belum'
                ? 'proses'
                : pelanggaran.status_pembinaan,
    });

    return (
        <form
            className="grid gap-4 sm:grid-cols-2"
            onSubmit={(e) => {
                e.preventDefault();
                form.submit(endpoint.pelanggaran.pembinaan(pelanggaran.id), {
                    onSuccess: () => form.reset('tindakan', 'catatan'),
                });
            }}
        >
            <FormField
                label="Tanggal"
                htmlFor="tanggal"
                error={form.errors.tanggal}
            >
                <Input
                    id="tanggal"
                    type="date"
                    min={pelanggaran.tanggal}
                    max={hariIni()}
                    value={form.data.tanggal}
                    onChange={(e) => form.setData('tanggal', e.target.value)}
                    required
                />
            </FormField>
            <FormField
                label="Status setelah tindakan ini"
                error={form.errors.status_pembinaan}
            >
                <Pilihan
                    opsi={opsi.filter((o) => o.value !== 'belum')}
                    value={form.data.status_pembinaan}
                    onChange={(v) => form.setData('status_pembinaan', v)}
                />
            </FormField>
            <FormField
                label="Tindakan pembinaan"
                htmlFor="tindakan"
                error={form.errors.tindakan}
                className="sm:col-span-2"
            >
                <Textarea
                    id="tindakan"
                    value={form.data.tindakan}
                    onChange={(e) => form.setData('tindakan', e.target.value)}
                    placeholder="mis. teguran lisan, hafalan tambahan, pemanggilan orang tua"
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
                    onChange={(e) => form.setData('catatan', e.target.value)}
                />
            </FormField>
            <div className="sm:col-span-2">
                <Button
                    type="submit"
                    disabled={
                        form.processing || form.data.tindakan.trim() === ''
                    }
                >
                    {form.processing && <Spinner />} Simpan tindakan
                </Button>
            </div>
        </form>
    );
}

function TampilanPelanggaran({
    pelanggaran,
    totalPoinSiswa,
    bolehMembina,
    opsi,
}: Props) {
    const { can } = useAkun();
    const p = pelanggaran;

    return (
        <>
            <Head title="Detail Pelanggaran" />
            <div className="flex flex-1 flex-col gap-6">
                <PageHeader
                    title={p.kategori}
                    description={`${p.siswa.name} · ${formatTanggal(p.tanggal)}`}
                    actions={
                        <>
                            {can.petugasAsrama && (
                                <Button asChild variant="outline">
                                    <Link href={rute.pelanggaran}>
                                        <ArrowLeft /> Semua pelanggaran
                                    </Link>
                                </Button>
                            )}
                            {can.kelolaAsrama && (
                                <KonfirmasiAksi
                                    aksi={endpoint.pelanggaran.destroy(p.id)}
                                    judul="Hapus catatan pelanggaran ini?"
                                    deskripsi="Poin dan seluruh catatan pembinaannya ikut terhapus."
                                    labelKonfirmasi="Hapus"
                                    berbahaya
                                    trigger={
                                        <Button variant="ghost">
                                            <Trash2 /> Hapus
                                        </Button>
                                    }
                                />
                            )}
                        </>
                    }
                />

                <div className="grid gap-4 lg:grid-cols-3">
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">Rincian</CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-3 text-sm">
                            <div className="flex justify-between gap-2">
                                <span className="text-muted-foreground">
                                    Siswa
                                </span>
                                <Link
                                    href={rute.profilSiswa(p.siswa.id)}
                                    className="text-right font-medium hover:underline"
                                >
                                    {p.siswa.name}
                                </Link>
                            </div>
                            <div className="flex justify-between gap-2">
                                <span className="text-muted-foreground">
                                    Kamar
                                </span>
                                <span className="text-right">
                                    {p.siswa.kamar ?? '-'}
                                </span>
                            </div>
                            <div className="flex justify-between gap-2">
                                <span className="text-muted-foreground">
                                    Tingkat
                                </span>
                                <StatusBadge
                                    status={p.tingkat}
                                    label={p.tingkat_label}
                                />
                            </div>
                            <div className="flex justify-between gap-2">
                                <span className="text-muted-foreground">
                                    Poin
                                </span>
                                <span className="font-medium">
                                    +{p.poin} (total siswa: {totalPoinSiswa})
                                </span>
                            </div>
                            <div className="flex justify-between gap-2">
                                <span className="text-muted-foreground">
                                    Pembinaan
                                </span>
                                <StatusBadge
                                    status={p.status_pembinaan}
                                    label={p.status_pembinaan_label}
                                />
                            </div>
                            <div className="flex justify-between gap-2">
                                <span className="text-muted-foreground">
                                    Dicatat oleh
                                </span>
                                <span className="text-right">
                                    {p.dicatat_oleh}
                                </span>
                            </div>
                            {p.deskripsi && (
                                <p className="rounded-md bg-muted p-3 whitespace-pre-line">
                                    {p.deskripsi}
                                </p>
                            )}
                        </CardContent>
                    </Card>

                    <Card className="lg:col-span-2">
                        <CardHeader>
                            <CardTitle className="text-base">
                                Tindak lanjut pembinaan
                            </CardTitle>
                            <CardDescription>
                                {p.pembinaan.length === 0
                                    ? 'Belum ada tindakan.'
                                    : `${p.pembinaan.length} tindakan tercatat.`}
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-6">
                            {p.pembinaan.length > 0 && (
                                <ol className="relative space-y-4 border-l pl-6">
                                    {p.pembinaan.map((b) => (
                                        <li key={b.id} className="relative">
                                            <span className="absolute top-1.5 -left-[29px] size-2.5 rounded-full bg-primary" />
                                            <div className="text-xs text-muted-foreground">
                                                {formatTanggal(b.tanggal)} ·{' '}
                                                {b.ditangani_oleh}
                                            </div>
                                            <p className="text-sm whitespace-pre-line">
                                                {b.tindakan}
                                            </p>
                                            {b.catatan && (
                                                <p className="text-xs whitespace-pre-line text-muted-foreground">
                                                    {b.catatan}
                                                </p>
                                            )}
                                        </li>
                                    ))}
                                </ol>
                            )}
                            {bolehMembina && (
                                <FormPembinaan
                                    pelanggaran={p}
                                    opsi={opsi.status}
                                />
                            )}
                        </CardContent>
                    </Card>
                </div>
            </div>
        </>
    );
}

// Halaman ini juga dibuka siswa (miliknya sendiri) yang tidak punya akses ke daftar pelanggaran,
// jadi breadcrumb tidak menautkan ke daftar.

export default function DetailPelanggaran({
    pelanggaran,
    meta,
}: {
    pelanggaran: Props['pelanggaran'];
    meta: { total_poin_siswa: number; boleh_membina: boolean };
}) {
    const status = useReferensi()?.statusPembinaan ?? [];

    // Setelah dihapus, server mengarahkan kembali ke daftar pelanggaran.
    return (
        <TampilanPelanggaran
            pelanggaran={pelanggaran}
            totalPoinSiswa={meta.total_poin_siswa}
            bolehMembina={meta.boleh_membina}
            opsi={{ status }}
        />
    );
}
