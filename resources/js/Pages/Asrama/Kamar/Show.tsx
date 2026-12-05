import { ArrowLeft, ArrowRightLeft, LogOut, UserPlus } from 'lucide-react';
import { useState } from 'react';
import CariOpsi from '@/Components/cari-opsi';
import FormField from '@/Components/form-field';
import InputError from '@/Components/input-error';
import Kosong from '@/Components/kosong';
import PageHeader from '@/Components/page-header';
import Pilihan from '@/Components/pilihan';
import { Button } from '@/Components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/Components/ui/card';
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
import { formatTanggal, hariIni } from '@/lib/format';
import type { Opsi } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { useForm } from '@/hooks/use-form';
import { endpoint } from '@/lib/endpoint';
import { rute } from '@/lib/rute';
import { useAkun } from '@/hooks/use-auth';

type Penghuni = {
    id: number;
    siswa: { id: number; name: string; nomor_induk: string | null };
    no_kasur: string | null;
    tanggal_masuk: string;
    tanggal_keluar: string | null;
    alasan_keluar: string | null;
};

type Props = {
    kamar: {
        id: number;
        nama: string;
        lantai: number | null;
        kapasitas: number;
        keterangan: string | null;
        is_active: boolean;
        gedung: { id: number; nama: string; peruntukan: 'L' | 'P' | null };
    };
    penghuniAktif: Penghuni[];
    riwayat: Penghuni[];
    opsi: { siswaBelumDitempatkan: Opsi[]; kamarTujuan: Opsi[] } | null;
};

type Dialognya =
    | { jenis: 'tempatkan' }
    | { jenis: 'pindah'; penghuni: Penghuni }
    | { jenis: 'keluar'; penghuni: Penghuni }
    | null;

/**
 * Error validasi umum (kamar penuh/nonaktif, penempatan berakhir) dikirim dengan kunci kamar/penghuni.
 * Penolakan peruntukan putra/putri memakai kunci user_id; di form yang tidak punya field siswa
 * (pindah kamar) pesan itu juga ditampilkan di sini.
 */
function errorUmum(
    errors: Record<string, string | undefined>,
    termasukSiswa = false,
) {
    return (
        errors.kamar ??
        errors.penghuni ??
        (termasukSiswa ? errors.user_id : undefined)
    );
}

function DialogTempatkan({
    kamarId,
    opsi,
    onClose,
}: {
    kamarId: number;
    opsi: Opsi[];
    onClose: () => void;
}) {
    const form = useForm({
        user_id: '',
        no_kasur: '',
        tanggal_masuk: hariIni(),
    });

    return (
        <DialogContent>
            <DialogHeader>
                <DialogTitle>Tempatkan siswa</DialogTitle>
                <DialogDescription>
                    Hanya siswa aktif yang belum menghuni kamar mana pun yang
                    ditampilkan.
                </DialogDescription>
            </DialogHeader>
            <form
                className="grid gap-4"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.submit(endpoint.kamar.tempatkan(kamarId), {
                        onSuccess: onClose,
                    });
                }}
            >
                <FormField label="Siswa" error={form.errors.user_id}>
                    <CariOpsi
                        opsi={opsi}
                        value={form.data.user_id}
                        onChange={(v) => form.setData('user_id', v)}
                        placeholder="Pilih siswa…"
                    />
                </FormField>
                <div className="grid gap-4 sm:grid-cols-2">
                    <FormField
                        label="Nomor kasur"
                        htmlFor="no_kasur"
                        error={form.errors.no_kasur}
                    >
                        <Input
                            id="no_kasur"
                            value={form.data.no_kasur}
                            onChange={(e) =>
                                form.setData('no_kasur', e.target.value)
                            }
                        />
                    </FormField>
                    <FormField
                        label="Tanggal masuk"
                        htmlFor="tanggal_masuk"
                        error={form.errors.tanggal_masuk}
                    >
                        <Input
                            id="tanggal_masuk"
                            type="date"
                            value={form.data.tanggal_masuk}
                            onChange={(e) =>
                                form.setData('tanggal_masuk', e.target.value)
                            }
                            required
                        />
                    </FormField>
                </div>
                <InputError message={errorUmum(form.errors)} />
                <DialogFooter>
                    <Button type="button" variant="outline" onClick={onClose}>
                        Batal
                    </Button>
                    <Button
                        type="submit"
                        disabled={form.processing || form.data.user_id === ''}
                    >
                        {form.processing && <Spinner />} Tempatkan
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    );
}

function DialogPindah({
    penghuni,
    opsi,
    onClose,
}: {
    penghuni: Penghuni;
    opsi: Opsi[];
    onClose: () => void;
}) {
    const form = useForm({
        kamar_tujuan_id: '',
        tanggal: hariIni(),
        no_kasur: '',
    });

    return (
        <DialogContent>
            <DialogHeader>
                <DialogTitle>Pindahkan {penghuni.siswa.name}</DialogTitle>
                <DialogDescription>
                    Penempatan lama ditutup pada tanggal pindah, lalu penempatan
                    baru dibuat.
                </DialogDescription>
            </DialogHeader>
            <form
                className="grid gap-4"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.submit(endpoint.penghuni.pindah(penghuni.id), {
                        onSuccess: onClose,
                    });
                }}
            >
                <FormField
                    label="Kamar tujuan"
                    error={form.errors.kamar_tujuan_id}
                >
                    {opsi.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            Tidak ada kamar lain yang masih punya tempat.
                        </p>
                    ) : (
                        <Pilihan
                            opsi={opsi}
                            value={form.data.kamar_tujuan_id}
                            onChange={(v) => form.setData('kamar_tujuan_id', v)}
                            placeholder="Pilih kamar…"
                        />
                    )}
                </FormField>
                <div className="grid gap-4 sm:grid-cols-2">
                    <FormField
                        label="Tanggal pindah"
                        htmlFor="tanggal"
                        error={form.errors.tanggal}
                    >
                        <Input
                            id="tanggal"
                            type="date"
                            value={form.data.tanggal}
                            onChange={(e) =>
                                form.setData('tanggal', e.target.value)
                            }
                            required
                        />
                    </FormField>
                    <FormField
                        label="Nomor kasur baru"
                        htmlFor="no_kasur_baru"
                        error={form.errors.no_kasur}
                    >
                        <Input
                            id="no_kasur_baru"
                            value={form.data.no_kasur}
                            onChange={(e) =>
                                form.setData('no_kasur', e.target.value)
                            }
                        />
                    </FormField>
                </div>
                <InputError message={errorUmum(form.errors, true)} />
                <DialogFooter>
                    <Button type="button" variant="outline" onClick={onClose}>
                        Batal
                    </Button>
                    <Button
                        type="submit"
                        disabled={
                            form.processing || form.data.kamar_tujuan_id === ''
                        }
                    >
                        {form.processing && <Spinner />} Pindahkan
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    );
}

const ALASAN_KELUAR = [
    'Lulus',
    'Keluar dari asrama',
    'Pindah sekolah',
    'Lainnya',
];

function DialogKeluar({
    penghuni,
    onClose,
}: {
    penghuni: Penghuni;
    onClose: () => void;
}) {
    const form = useForm({ tanggal_keluar: hariIni(), alasan_keluar: '' });

    return (
        <DialogContent>
            <DialogHeader>
                <DialogTitle>Keluarkan {penghuni.siswa.name}</DialogTitle>
                <DialogDescription>
                    Untuk pindah ke kamar lain, gunakan “Pindah”, bukan menu
                    ini.
                </DialogDescription>
            </DialogHeader>
            <form
                className="grid gap-4"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.submit(endpoint.penghuni.keluar(penghuni.id), {
                        onSuccess: onClose,
                    });
                }}
            >
                <FormField
                    label="Tanggal keluar"
                    htmlFor="tanggal_keluar"
                    error={form.errors.tanggal_keluar}
                >
                    <Input
                        id="tanggal_keluar"
                        type="date"
                        value={form.data.tanggal_keluar}
                        onChange={(e) =>
                            form.setData('tanggal_keluar', e.target.value)
                        }
                        required
                    />
                </FormField>
                <FormField
                    label="Alasan"
                    htmlFor="alasan_keluar"
                    error={form.errors.alasan_keluar}
                >
                    <div className="flex flex-wrap gap-2">
                        {ALASAN_KELUAR.map((a) => (
                            <Button
                                key={a}
                                type="button"
                                size="sm"
                                variant={
                                    form.data.alasan_keluar === a
                                        ? 'default'
                                        : 'outline'
                                }
                                onClick={() => form.setData('alasan_keluar', a)}
                            >
                                {a}
                            </Button>
                        ))}
                    </div>
                    <Input
                        id="alasan_keluar"
                        value={form.data.alasan_keluar}
                        onChange={(e) =>
                            form.setData('alasan_keluar', e.target.value)
                        }
                        placeholder="atau tulis alasan lain"
                    />
                </FormField>
                <InputError message={errorUmum(form.errors)} />
                <DialogFooter>
                    <Button type="button" variant="outline" onClick={onClose}>
                        Batal
                    </Button>
                    <Button
                        type="submit"
                        variant="destructive"
                        disabled={
                            form.processing ||
                            form.data.alasan_keluar.trim() === ''
                        }
                    >
                        {form.processing && <Spinner />} Keluarkan
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    );
}

function TampilanKamar({ kamar, penghuniAktif, riwayat, opsi }: Props) {
    const [dialog, setDialog] = useState<Dialognya>(null);
    const tutup = () => setDialog(null);
    const sisa = kamar.kapasitas - penghuniAktif.length;

    return (
        <>
            <Head title={`Kamar ${kamar.nama}`} />
            <div className="flex flex-1 flex-col gap-6">
                <PageHeader
                    title={`Kamar ${kamar.nama}`}
                    description={`${kamar.gedung.nama}${kamar.lantai !== null ? ` · Lantai ${kamar.lantai}` : ''} · ${penghuniAktif.length}/${kamar.kapasitas} terisi`}
                    actions={
                        <>
                            <Button asChild variant="outline">
                                <Link href={rute.kamar}>
                                    <ArrowLeft /> Semua kamar
                                </Link>
                            </Button>
                            {opsi && (
                                <Button
                                    onClick={() =>
                                        setDialog({ jenis: 'tempatkan' })
                                    }
                                    disabled={sisa <= 0 || !kamar.is_active}
                                >
                                    <UserPlus /> Tempatkan siswa
                                </Button>
                            )}
                        </>
                    }
                />
                {kamar.keterangan && (
                    <p className="text-sm text-muted-foreground">
                        {kamar.keterangan}
                    </p>
                )}

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">
                            Penghuni saat ini
                        </CardTitle>
                        <CardDescription>
                            {sisa > 0
                                ? `${sisa} tempat tersisa`
                                : 'Kamar penuh'}
                            {!kamar.is_active && ' · kamar nonaktif'}
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        {penghuniAktif.length === 0 ? (
                            <Kosong>Kamar ini kosong.</Kosong>
                        ) : (
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Siswa</TableHead>
                                        <TableHead>Kasur</TableHead>
                                        <TableHead>Sejak</TableHead>
                                        {opsi && <TableHead className="w-48" />}
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {penghuniAktif.map((p) => (
                                        <TableRow key={p.id}>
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
                                                    {p.siswa.nomor_induk ?? '-'}
                                                </div>
                                            </TableCell>
                                            <TableCell>
                                                {p.no_kasur ?? '-'}
                                            </TableCell>
                                            <TableCell>
                                                {formatTanggal(p.tanggal_masuk)}
                                            </TableCell>
                                            {opsi && (
                                                <TableCell>
                                                    <div className="flex justify-end gap-1">
                                                        <Button
                                                            size="sm"
                                                            variant="outline"
                                                            onClick={() =>
                                                                setDialog({
                                                                    jenis: 'pindah',
                                                                    penghuni: p,
                                                                })
                                                            }
                                                        >
                                                            <ArrowRightLeft />{' '}
                                                            Pindah
                                                        </Button>
                                                        <Button
                                                            size="sm"
                                                            variant="ghost"
                                                            onClick={() =>
                                                                setDialog({
                                                                    jenis: 'keluar',
                                                                    penghuni: p,
                                                                })
                                                            }
                                                        >
                                                            <LogOut /> Keluarkan
                                                        </Button>
                                                    </div>
                                                </TableCell>
                                            )}
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        )}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">
                            Riwayat penghuni
                        </CardTitle>
                    </CardHeader>
                    <CardContent>
                        {riwayat.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                Belum ada riwayat.
                            </p>
                        ) : (
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Siswa</TableHead>
                                        <TableHead>Masuk</TableHead>
                                        <TableHead>Keluar</TableHead>
                                        <TableHead>Alasan</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {riwayat.map((p) => (
                                        <TableRow key={p.id}>
                                            <TableCell>
                                                {p.siswa.name}
                                            </TableCell>
                                            <TableCell>
                                                {formatTanggal(p.tanggal_masuk)}
                                            </TableCell>
                                            <TableCell>
                                                {formatTanggal(
                                                    p.tanggal_keluar,
                                                )}
                                            </TableCell>
                                            <TableCell className="whitespace-normal">
                                                {p.alasan_keluar ?? '-'}
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        )}
                    </CardContent>
                </Card>
            </div>

            <Dialog open={dialog !== null} onOpenChange={(o) => !o && tutup()}>
                {dialog?.jenis === 'tempatkan' && opsi && (
                    <DialogTempatkan
                        kamarId={kamar.id}
                        opsi={opsi.siswaBelumDitempatkan}
                        onClose={tutup}
                    />
                )}
                {dialog?.jenis === 'pindah' && opsi && (
                    <DialogPindah
                        penghuni={dialog.penghuni}
                        opsi={opsi.kamarTujuan}
                        onClose={tutup}
                    />
                )}
                {dialog?.jenis === 'keluar' && (
                    <DialogKeluar penghuni={dialog.penghuni} onClose={tutup} />
                )}
            </Dialog>
        </>
    );
}

type KamarApi = Props['kamar'] & {
    penghuni_aktif: Penghuni[];
    riwayat: Penghuni[];
};

export default function DetailKamar({
    kamar,
    opsiSiswaTanpaKamar,
    opsiKamarTersedia,
}: {
    kamar: KamarApi;
    opsiSiswaTanpaKamar: Opsi[];
    opsiKamarTersedia: Opsi[];
}) {
    // Hanya admin/pengelola yang menempatkan & memindahkan penghuni; musyrif cukup melihat.
    const { can } = useAkun();

    return (
        <TampilanKamar
            kamar={kamar}
            penghuniAktif={kamar.penghuni_aktif}
            riwayat={kamar.riwayat}
            opsi={
                can.kelolaAsrama
                    ? {
                          siswaBelumDitempatkan: opsiSiswaTanpaKamar,
                          kamarTujuan: opsiKamarTersedia,
                      }
                    : null
            }
        />
    );
}
