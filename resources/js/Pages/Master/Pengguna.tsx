import { Head, Link } from '@inertiajs/react';
import { DatabaseZap, ExternalLink, Pencil, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import FormField from '@/Components/form-field';
import KonfirmasiAksi from '@/Components/konfirmasi-aksi';
import KotakCari from '@/Components/kotak-cari';
import PageHeader from '@/Components/page-header';
import DaftarApi from '@/Components/daftar-api';
import PanelSinkronisasi from '@/Components/panel-sinkronisasi';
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
import { useFilter } from '@/hooks/use-filter';
import type { InfoSinkronisasi, Opsi, Paginated, SumberData } from '@/types';
import { useForm } from '@/hooks/use-form';
import { endpoint } from '@/lib/endpoint';
import { rute } from '@/lib/rute';
import { formatWaktu } from '@/lib/format';
import { useReferensi } from '@/hooks/use-auth';

type Pengguna = {
    id: number;
    name: string;
    /** Hanya akun lokal; email akun Master Data tidak disimpan di SiBoard. */
    email: string | null;
    role: string;
    role_label: string;
    kategori: string | null;
    kategori_label: string | null;
    nomor_induk: string | null;
    jenis_kelamin: string | null;
    no_hp: string | null;
    is_active: boolean;
    kamar: string | null;
    sumber: SumberData;
    master_user_id: number | null;
    jenis_master: 'siswa' | 'karyawan' | null;
    /** Peran menurut Master Data (siswa/guru/karyawan/musyrif). */
    peran_master: string | null;
    peran_master_label: string | null;
    status_master: string | null;
    status_master_label: string | null;
    synced_at: string | null;
    /** Kolom yang dikelola Master Data (dikunci di formulir). */
    terkunci: string[];
    /** Peran yang boleh dipilih untuk akun ini. */
    peran_boleh: string[];
};

type OpsiPengguna = {
    role: Opsi[];
    webMaster: string | null;
};

const OPSI_JK: Opsi[] = [
    { value: 'L', label: 'Laki-laki' },
    { value: 'P', label: 'Perempuan' },
];

const OPSI_STATUS: Opsi[] = [
    { value: 'aktif', label: 'Aktif' },
    { value: 'nonaktif', label: 'Nonaktif' },
];

const OPSI_SUMBER: Opsi[] = [
    { value: 'master', label: 'Dari Master Data' },
    { value: 'lokal', label: 'Akun lokal' },
];

function LabelSumber({ sumber }: { sumber: SumberData }) {
    return sumber === 'master' ? (
        <StatusBadge status="info" nada="info" label="Master Data" />
    ) : (
        <StatusBadge status="lokal" label="Lokal" />
    );
}

function DialogPengguna({
    pengguna,
    opsi,
    onClose,
}: {
    pengguna: Pengguna | null;
    opsi: OpsiPengguna;
    onClose: () => void;
}) {
    const baru = pengguna === null;
    const dariMaster = pengguna?.sumber === 'master';
    const terkunci = (kolom: string) =>
        pengguna?.terkunci.includes(kolom) ?? false;

    // Akun baru (lokal) tidak boleh berperan siswa; siswa wajib dari Master Data.
    const peranBoleh = pengguna?.peran_boleh ?? [
        'admin',
        'pengelola',
        'musyrif',
        'guru',
        'karyawan',
    ];
    const opsiPeran = opsi.role.filter((r) => peranBoleh.includes(r.value));
    const siswaMaster = pengguna?.jenis_master === 'siswa';

    const form = useForm({
        name: pengguna?.name ?? '',
        email: pengguna?.email ?? '',
        role: pengguna?.role ?? 'pengelola',
        nomor_induk: pengguna?.nomor_induk ?? '',
        jenis_kelamin: pengguna?.jenis_kelamin ?? '',
        no_hp: pengguna?.no_hp ?? '',
        is_active: pengguna?.is_active ?? true,
        password: '',
    });

    const simpan = (e: React.FormEvent) => {
        e.preventDefault();
        form.submit(
            baru
                ? endpoint.pengguna.store()
                : endpoint.pengguna.update(pengguna.id),
            { onSuccess: onClose },
        );
    };

    return (
        <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
            <DialogHeader>
                <DialogTitle>
                    {baru ? 'Tambah akun lokal' : `Ubah ${pengguna.name}`}
                </DialogTitle>
                <DialogDescription>
                    {baru
                        ? 'Akun lokal hanya untuk petugas yang tidak tercatat di Master Data (mis. admin TI). Siswa, guru, dan karyawan ditambahkan di Master Data lalu disinkronkan.'
                        : 'Peran menentukan menu yang bisa dibuka. Hanya siswa yang presensi di SiBoard; guru & karyawan presensi di aplikasi Presensi Pegawai.'}
                </DialogDescription>
            </DialogHeader>

            {dariMaster && (
                <div className="flex gap-3 rounded-md border border-sky-200 bg-sky-50 p-3 text-sm text-sky-900 dark:border-sky-900 dark:bg-sky-950 dark:text-sky-100">
                    <DatabaseZap className="mt-0.5 size-4 shrink-0" />
                    <div className="space-y-1">
                        <p>
                            Identitas, status aktif, kata sandi, dan peran
                            {pengguna.peran_master_label && (
                                <>
                                    {' '}
                                    (
                                    <strong>
                                        {pengguna.peran_master_label}
                                    </strong>
                                    )
                                </>
                            )}{' '}
                            akun ini dikelola <strong>Master Data</strong>.
                            {!siswaMaster &&
                                ' Di SiBoard Anda hanya bisa menjadikannya pengelola atau admin, atau mengembalikannya ke peran Master Data. Musyrif ditetapkan di Master Data (menu Guru/Karyawan).'}{' '}
                            Unit, kontak, dan data lainnya
                            {siswaMaster ? (
                                <>
                                    {' '}
                                    tampil di{' '}
                                    <Link
                                        href={rute.profilSiswa(pengguna.id)}
                                        className="underline"
                                    >
                                        profil siswa
                                    </Link>
                                    .
                                </>
                            ) : (
                                ' ada di Master Data.'
                            )}
                        </p>
                        <p className="text-xs opacity-80">
                            Terakhir disinkronkan{' '}
                            {formatWaktu(pengguna.synced_at)}
                            {opsi.webMaster && (
                                <>
                                    {' · '}
                                    <a
                                        href={opsi.webMaster}
                                        target="_blank"
                                        rel="noreferrer"
                                        className="inline-flex items-center gap-1 underline"
                                    >
                                        Buka Master Data{' '}
                                        <ExternalLink className="size-3" />
                                    </a>
                                </>
                            )}
                        </p>
                    </div>
                </div>
            )}

            <form onSubmit={simpan} className="grid gap-4 sm:grid-cols-2">
                <FormField
                    label="Nama lengkap"
                    htmlFor="name"
                    error={form.errors.name}
                    className="sm:col-span-2"
                >
                    <Input
                        id="name"
                        value={form.data.name}
                        onChange={(e) => form.setData('name', e.target.value)}
                        disabled={terkunci('name')}
                        required
                    />
                </FormField>
                {!dariMaster && (
                    <FormField
                        label="Email"
                        htmlFor="email"
                        error={form.errors.email}
                    >
                        <Input
                            id="email"
                            type="email"
                            value={form.data.email}
                            onChange={(e) =>
                                form.setData('email', e.target.value)
                            }
                            required
                        />
                    </FormField>
                )}
                <FormField
                    label={
                        dariMaster
                            ? siswaMaster
                                ? 'NISN'
                                : 'NIP / NUPTK'
                            : 'Nomor induk'
                    }
                    htmlFor="nomor_induk"
                    error={form.errors.nomor_induk}
                >
                    <Input
                        id="nomor_induk"
                        value={form.data.nomor_induk}
                        onChange={(e) =>
                            form.setData('nomor_induk', e.target.value)
                        }
                        disabled={terkunci('nomor_induk')}
                    />
                </FormField>
                <FormField
                    label="Peran"
                    htmlFor="role"
                    error={form.errors.role}
                >
                    <Pilihan
                        id="role"
                        opsi={opsiPeran}
                        value={form.data.role}
                        disabled={opsiPeran.length <= 1}
                        onChange={(v) => form.setData('role', v)}
                    />
                </FormField>
                <FormField
                    label="Jenis kelamin"
                    htmlFor="jenis_kelamin"
                    error={form.errors.jenis_kelamin}
                >
                    <Pilihan
                        id="jenis_kelamin"
                        opsi={OPSI_JK}
                        value={form.data.jenis_kelamin}
                        onChange={(v) => form.setData('jenis_kelamin', v)}
                        kosongLabel="Tidak diisi"
                        disabled={terkunci('jenis_kelamin')}
                    />
                </FormField>
                {!dariMaster && (
                    <FormField
                        label="Nomor HP"
                        htmlFor="no_hp"
                        error={form.errors.no_hp}
                    >
                        <Input
                            id="no_hp"
                            inputMode="tel"
                            value={form.data.no_hp}
                            onChange={(e) =>
                                form.setData('no_hp', e.target.value)
                            }
                        />
                    </FormField>
                )}

                {!dariMaster && (
                    <>
                        <FormField
                            label={baru ? 'Kata sandi' : 'Kata sandi baru'}
                            htmlFor="password"
                            error={form.errors.password}
                            hint={
                                baru
                                    ? undefined
                                    : 'Kosongkan bila tidak diganti.'
                            }
                        >
                            <Input
                                id="password"
                                type="password"
                                autoComplete="new-password"
                                value={form.data.password}
                                onChange={(e) =>
                                    form.setData('password', e.target.value)
                                }
                                required={baru}
                            />
                        </FormField>
                        <div className="flex items-center gap-3 self-end pb-2">
                            <Switch
                                id="is_active"
                                checked={form.data.is_active}
                                onCheckedChange={(v) =>
                                    form.setData('is_active', v)
                                }
                            />
                            <Label htmlFor="is_active">Akun aktif</Label>
                        </div>
                    </>
                )}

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

export default function HalamanPengguna({
    pengguna,
    sinkronisasi,
}: {
    pengguna: Paginated<Pengguna>;
    sinkronisasi: InfoSinkronisasi;
}) {
    const { filter, terapkan, keHalaman } = useFilter({
        q: '',
        role: '',
        status: '',
        sumber: '',
    });
    const daftar = pengguna;
    const referensi = useReferensi();
    const opsi: OpsiPengguna = {
        role: referensi?.role ?? [],
        webMaster: referensi?.masterData.webUrl ?? null,
    };

    const [dialog, setDialog] = useState<{
        buka: boolean;
        data: Pengguna | null;
    }>({
        buka: false,
        data: null,
    });

    return (
        <>
            <Head title="Pengguna" />
            <div className="flex flex-1 flex-col gap-6">
                <PanelSinkronisasi info={sinkronisasi} />

                <div className="flex flex-col gap-4 rounded-xl border bg-card p-6 text-card-foreground shadow-xs">
                    <PageHeader
                        title="Pengguna"
                        description="Siswa asrama, guru, dan karyawan dari Master Data, ditambah akun lokal SiBoard."
                        actions={
                            <Button
                                variant="outline"
                                onClick={() =>
                                    setDialog({ buka: true, data: null })
                                }
                            >
                                <Plus /> Akun lokal
                            </Button>
                        }
                    />

                    <div className="flex flex-col gap-2 sm:flex-row">
                        <KotakCari
                            nilai={filter.q}
                            onCari={(q) => terapkan({ q })}
                            placeholder="Cari nama, email, NISN/NIP…"
                        />
                        <Pilihan
                            className="sm:w-48"
                            opsi={opsi.role}
                            value={filter.role}
                            onChange={(role) => terapkan({ role })}
                            kosongLabel="Semua peran"
                        />
                        <Pilihan
                            className="sm:w-48"
                            opsi={OPSI_SUMBER}
                            value={filter.sumber}
                            onChange={(sumber) => terapkan({ sumber })}
                            kosongLabel="Semua sumber"
                        />
                        <Pilihan
                            className="sm:w-40"
                            opsi={OPSI_STATUS}
                            value={filter.status}
                            onChange={(status) => terapkan({ status })}
                            kosongLabel="Semua status"
                        />
                    </div>

                    <DaftarApi
                        hasil={daftar}
                        kosong="Tidak ada pengguna yang cocok dengan filter."
                        onHalaman={keHalaman}
                    >
                        {(data) => (
                            <div className="overflow-hidden rounded-md border">
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>Nama</TableHead>
                                            <TableHead>Sumber</TableHead>
                                            <TableHead>Peran</TableHead>
                                            <TableHead>
                                                Presensi asrama
                                            </TableHead>
                                            <TableHead>Nomor induk</TableHead>
                                            <TableHead>Kamar</TableHead>
                                            <TableHead>Status</TableHead>
                                            <TableHead className="w-24" />
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {data.map((p) => (
                                            <TableRow key={p.id}>
                                                <TableCell>
                                                    <div className="font-medium">
                                                        {p.name}
                                                    </div>
                                                    {p.email && (
                                                        <div className="text-xs text-muted-foreground">
                                                            {p.email}
                                                        </div>
                                                    )}
                                                </TableCell>
                                                <TableCell>
                                                    <LabelSumber
                                                        sumber={p.sumber}
                                                    />
                                                </TableCell>
                                                <TableCell>
                                                    {p.role_label}
                                                </TableCell>
                                                <TableCell>
                                                    {p.kategori_label ?? '-'}
                                                </TableCell>
                                                <TableCell>
                                                    {p.nomor_induk ?? '-'}
                                                </TableCell>
                                                <TableCell>
                                                    {p.kamar ?? '-'}
                                                </TableCell>
                                                <TableCell>
                                                    {p.is_active ? (
                                                        <StatusBadge
                                                            status="aktif"
                                                            label="Aktif"
                                                        />
                                                    ) : (
                                                        <StatusBadge
                                                            status={
                                                                p.status_master ??
                                                                'nonaktif'
                                                            }
                                                            label={
                                                                p.status_master_label ??
                                                                'Nonaktif'
                                                            }
                                                        />
                                                    )}
                                                </TableCell>
                                                <TableCell>
                                                    <div className="flex justify-end gap-1">
                                                        <Button
                                                            size="icon"
                                                            variant="ghost"
                                                            aria-label={`Ubah ${p.name}`}
                                                            onClick={() =>
                                                                setDialog({
                                                                    buka: true,
                                                                    data: p,
                                                                })
                                                            }
                                                        >
                                                            <Pencil />
                                                        </Button>
                                                        {p.sumber ===
                                                            'lokal' && (
                                                            <KonfirmasiAksi
                                                                aksi={endpoint.pengguna.destroy(
                                                                    p.id,
                                                                )}
                                                                judul={`Hapus ${p.name}?`}
                                                                deskripsi="Akun yang sudah punya riwayat (penghuni, izin, pelanggaran, dsb.) tidak bisa dihapus; nonaktifkan saja."
                                                                labelKonfirmasi="Hapus"
                                                                berbahaya
                                                                trigger={
                                                                    <Button
                                                                        size="icon"
                                                                        variant="ghost"
                                                                        aria-label={`Hapus ${p.name}`}
                                                                    >
                                                                        <Trash2 />
                                                                    </Button>
                                                                }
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
            </div>

            <Dialog
                open={dialog.buka}
                onOpenChange={(buka) => setDialog((d) => ({ ...d, buka }))}
            >
                {dialog.buka && (
                    <DialogPengguna
                        key={dialog.data?.id ?? 'baru'}
                        pengguna={dialog.data}
                        opsi={opsi}
                        onClose={() => setDialog({ buka: false, data: null })}
                    />
                )}
            </Dialog>
        </>
    );
}
