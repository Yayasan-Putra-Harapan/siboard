import { Pencil, Plus, UsersRound } from 'lucide-react';
import { useState } from 'react';
import CariOpsi from '@/Components/cari-opsi';
import FormField from '@/Components/form-field';
import DialogBukti from '@/Components/izin/dialog-bukti';
import DialogDispensasi from '@/Components/izin/dialog-dispensasi';
import InputBukti from '@/Components/izin/input-bukti';
import KonfirmasiAksi from '@/Components/konfirmasi-aksi';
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
import { Tabs, TabsList, TabsTrigger } from '@/Components/ui/tabs';
import { Textarea } from '@/Components/ui/textarea';
import { useFilter } from '@/hooks/use-filter';
import { formatWaktu, sekarang } from '@/lib/format';
import type { Opsi, Paginated, RingkasSiswa } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { useForm } from '@/hooks/use-form';
import { useAkun, useReferensi } from '@/hooks/use-auth';
import { endpoint } from '@/lib/endpoint';
import { rute } from '@/lib/rute';

type AksiIzin = 'setujui' | 'tolak' | 'batalkan' | 'keluar' | 'kembali';

type Izin = {
    id: number;
    siswa: RingkasSiswa;
    jenis: 'keluar' | 'pulang' | 'sakit' | 'dispensasi';
    jenis_label: string;
    alasan: string;
    tujuan: string | null;
    penjemput: string | null;
    mulai: string;
    rencana_kembali: string;
    status: string;
    status_label: string;
    terlambat: boolean;
    keluar_at: string | null;
    kembali_at: string | null;
    catatan_petugas: string | null;
    bukti_url: string | null;
    bisa_ubah: boolean;
    diajukan_oleh: string;
    diproses_oleh: string | null;
    aksi: AksiIzin[];
};

type Tab = 'menunggu' | 'aktif' | 'terlambat' | 'riwayat' | 'semua';

type OpsiIzin = { jenis: Opsi[]; siswa: Opsi[] };

const TAB: { value: Tab; label: string }[] = [
    { value: 'menunggu', label: 'Menunggu' },
    { value: 'aktif', label: 'Berjalan' },
    { value: 'terlambat', label: 'Terlambat kembali' },
    { value: 'riwayat', label: 'Riwayat' },
    { value: 'semua', label: 'Semua' },
];

function TombolAksi({ izin, aksi }: { izin: Izin; aksi: AksiIzin }) {
    const target = endpoint.izin.proses(izin.id, aksi);
    const nama = izin.siswa.name;

    switch (aksi) {
        case 'setujui':
            return (
                <KonfirmasiAksi
                    aksi={target}
                    label="Setujui"
                    judul={`Setujui izin ${nama}?`}
                    catatan
                />
            );
        case 'tolak':
            return (
                <KonfirmasiAksi
                    aksi={target}
                    label="Tolak"
                    judul={`Tolak izin ${nama}?`}
                    catatan
                    catatanWajib
                    berbahaya
                />
            );
        case 'batalkan':
            return (
                <KonfirmasiAksi
                    aksi={target}
                    label="Batalkan"
                    judul={
                        izin.jenis === 'dispensasi'
                            ? `Batalkan dispensasi ${nama}?`
                            : 'Batalkan pengajuan izin ini?'
                    }
                    deskripsi={
                        izin.jenis === 'dispensasi'
                            ? 'Mis. siswa batal ikut kegiatan. Sesi presensi selama kegiatan kembali wajib.'
                            : undefined
                    }
                    labelKonfirmasi="Ya, batalkan"
                    berbahaya
                />
            );
        case 'keluar':
            return (
                <KonfirmasiAksi
                    aksi={target}
                    label="Catat keluar"
                    judul={`${nama} keluar sekarang?`}
                    deskripsi={`Rencana kembali ${formatWaktu(izin.rencana_kembali)}.`}
                />
            );
        case 'kembali':
            return (
                <KonfirmasiAksi
                    aksi={target}
                    label={
                        izin.jenis === 'sakit' || izin.jenis === 'dispensasi'
                            ? 'Tandai selesai'
                            : 'Catat kembali'
                    }
                    judul={
                        izin.jenis === 'sakit' || izin.jenis === 'dispensasi'
                            ? `${izin.jenis_label} ${nama} selesai?`
                            : `${nama} sudah kembali?`
                    }
                    deskripsi="Waktu kembali dicatat sekarang."
                    catatan
                />
            );
    }
}

/** Form izin: pengajuan baru, atau perubahan bila `izin` diisi. */
function DialogAjukan({
    opsi,
    petugas,
    izin,
    onClose,
}: {
    izin?: Izin;
    opsi: OpsiIzin;
    petugas: boolean;
    onClose: () => void;
}) {
    const form = useForm({
        siswa_id: '',
        jenis: (izin?.jenis ?? 'keluar') as string,
        alasan: izin?.alasan ?? '',
        tujuan: izin?.tujuan ?? '',
        penjemput: izin?.penjemput ?? '',
        bukti: null as File | null,
        // Input datetime-local memakai 'YYYY-MM-DDTHH:MM' (jam sekolah apa adanya).
        mulai: izin?.mulai.slice(0, 16) ?? sekarang(),
        rencana_kembali: izin?.rencana_kembali.slice(0, 16) ?? sekarang(3),
    });

    return (
        <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-xl">
            <DialogHeader>
                <DialogTitle>
                    {izin
                        ? petugas
                            ? `Ubah izin ${izin.siswa.name}`
                            : 'Ubah izin'
                        : petugas
                          ? 'Catat izin siswa'
                          : 'Ajukan izin'}
                </DialogTitle>
                <DialogDescription>
                    {izin
                        ? 'Hanya izin yang masih menunggu persetujuan yang bisa diubah.'
                        : petugas
                          ? 'Izin yang dicatat petugas langsung berstatus disetujui.'
                          : 'Pengajuan akan diperiksa musyrif atau pengelola asrama.'}
                </DialogDescription>
            </DialogHeader>
            <form
                className="grid gap-4 sm:grid-cols-2"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.transform((d) => {
                        // Siswa tidak mengirim siswa_id (server memakai akunnya sendiri).
                        // Saat mengubah, siswa pemilik izin tidak bisa diganti.
                        if (!petugas || izin) {
                            const { siswa_id: _abaikan, ...lainnya } = d;
                            return lainnya;
                        }
                        return d;
                    });
                    form.submit(
                        izin
                            ? endpoint.izin.update(izin.id)
                            : endpoint.izin.store(),
                        {
                            onSuccess: onClose,
                        },
                    );
                }}
            >
                {petugas && !izin && (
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
                )}
                <FormField label="Jenis izin" error={form.errors.jenis}>
                    <Pilihan
                        opsi={opsi.jenis}
                        value={form.data.jenis}
                        onChange={(v) => form.setData('jenis', v)}
                    />
                </FormField>
                <FormField
                    label="Tujuan"
                    htmlFor="tujuan"
                    error={form.errors.tujuan}
                >
                    <Input
                        id="tujuan"
                        required
                        value={form.data.tujuan}
                        onChange={(e) => form.setData('tujuan', e.target.value)}
                        placeholder={
                            form.data.jenis === 'sakit'
                                ? 'mis. UKS / klinik'
                                : 'mis. rumah, toko buku'
                        }
                    />
                </FormField>
                <FormField
                    label="Alasan"
                    htmlFor="alasan"
                    error={form.errors.alasan}
                    className="sm:col-span-2"
                >
                    <Textarea
                        id="alasan"
                        value={form.data.alasan}
                        onChange={(e) => form.setData('alasan', e.target.value)}
                        required
                    />
                </FormField>
                <FormField
                    label="Mulai"
                    htmlFor="mulai"
                    error={form.errors.mulai}
                >
                    <Input
                        id="mulai"
                        type="datetime-local"
                        value={form.data.mulai}
                        onChange={(e) => form.setData('mulai', e.target.value)}
                        required
                    />
                </FormField>
                <FormField
                    label="Rencana kembali"
                    htmlFor="rencana_kembali"
                    error={form.errors.rencana_kembali}
                >
                    <Input
                        id="rencana_kembali"
                        type="datetime-local"
                        value={form.data.rencana_kembali}
                        onChange={(e) =>
                            form.setData('rencana_kembali', e.target.value)
                        }
                        required
                    />
                </FormField>
                {form.data.jenis === 'pulang' && (
                    <FormField
                        label="Penjemput"
                        htmlFor="penjemput"
                        error={form.errors.penjemput}
                        className="sm:col-span-2"
                    >
                        <Input
                            id="penjemput"
                            required
                            value={form.data.penjemput}
                            onChange={(e) =>
                                form.setData('penjemput', e.target.value)
                            }
                            placeholder="mis. Ayah (Bapak Slamet)"
                        />
                    </FormField>
                )}
                <InputBukti
                    fotoLama={izin?.bukti_url}
                    file={form.data.bukti}
                    onChange={(f) => form.setData('bukti', f)}
                    error={form.errors.bukti}
                    className="sm:col-span-2"
                />
                <DialogFooter className="sm:col-span-2">
                    <Button type="button" variant="outline" onClick={onClose}>
                        Batal
                    </Button>
                    <Button
                        type="submit"
                        disabled={
                            form.processing ||
                            (petugas && !izin && form.data.siswa_id === '')
                        }
                    >
                        {form.processing && <Spinner />}{' '}
                        {izin
                            ? 'Simpan perubahan'
                            : petugas
                              ? 'Simpan'
                              : 'Kirim pengajuan'}
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    );
}

export default function HalamanIzin({
    izin,
    opsiSiswa,
}: {
    izin: Paginated<Izin> & { jumlah: Record<Tab, number> };
    // Siswa tidak memilih siswa (server memakai akunnya sendiri), jadi daftarnya kosong.
    opsiSiswa: Opsi[];
}) {
    const { can } = useAkun();
    const petugas = can.petugasAsrama;
    const [buka, setBuka] = useState(false);
    const [diubah, setDiubah] = useState<Izin | null>(null);
    const [dispensasi, setDispensasi] = useState(false);
    const { filter, terapkan, keHalaman } = useFilter({
        tab: 'menunggu' as Tab,
        q: '',
    });
    const daftar = izin;
    const jumlah = izin.jumlah;
    const opsi: OpsiIzin = {
        jenis: (useReferensi()?.jenisIzin ?? []).filter(
            (j) => j.value !== 'dispensasi',
        ),
        siswa: opsiSiswa,
    };

    return (
        <>
            <Head title={petugas ? 'Perizinan' : 'Izin Saya'} />
            <div className="flex flex-col gap-4 rounded-xl border bg-card p-6 text-card-foreground shadow-xs">
                <PageHeader
                    title={petugas ? 'Perizinan' : 'Izin Saya'}
                    description={
                        petugas
                            ? 'Pengajuan, persetujuan, serta pencatatan keluar dan kembalinya siswa.'
                            : 'Ajukan izin keluar, pulang, atau sakit dan pantau statusnya.'
                    }
                    actions={
                        <>
                            {petugas && (
                                <Button
                                    variant="outline"
                                    onClick={() => setDispensasi(true)}
                                >
                                    <UsersRound /> Dispensasi kegiatan
                                </Button>
                            )}
                            <Button onClick={() => setBuka(true)}>
                                <Plus />{' '}
                                {petugas ? 'Catat izin' : 'Ajukan izin'}
                            </Button>
                        </>
                    }
                />

                <div className="flex flex-col gap-2 lg:flex-row lg:items-center lg:justify-between">
                    <Tabs
                        value={filter.tab}
                        onValueChange={(tab) => terapkan({ tab: tab as Tab })}
                    >
                        <TabsList className="h-auto flex-wrap">
                            {TAB.map((t) => (
                                <TabsTrigger key={t.value} value={t.value}>
                                    {t.label}
                                    <span className="ml-1 rounded bg-muted px-1.5 text-xs tabular-nums">
                                        {jumlah?.[t.value] ?? '…'}
                                    </span>
                                </TabsTrigger>
                            ))}
                        </TabsList>
                    </Tabs>
                    {petugas && (
                        <KotakCari
                            nilai={filter.q}
                            onCari={(q) => terapkan({ q })}
                            placeholder="Cari nama / NIS siswa…"
                        />
                    )}
                </div>

                <DaftarApi
                    hasil={daftar}
                    kosong="Tidak ada izin pada tab ini."
                    onHalaman={keHalaman}
                >
                    {(data) => (
                        <div className="overflow-hidden rounded-md border">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        {petugas && (
                                            <TableHead>Siswa</TableHead>
                                        )}
                                        <TableHead>Izin</TableHead>
                                        <TableHead>Waktu</TableHead>
                                        <TableHead>Status</TableHead>
                                        <TableHead className="text-right">
                                            Aksi
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {data.map((i) => (
                                        <TableRow
                                            key={i.id}
                                            className="align-top"
                                        >
                                            {petugas && (
                                                <TableCell>
                                                    <Link
                                                        href={rute.profilSiswa(
                                                            i.siswa.id,
                                                        )}
                                                        className="font-medium hover:underline"
                                                    >
                                                        {i.siswa.name}
                                                    </Link>
                                                    <div className="text-xs text-muted-foreground">
                                                        {i.siswa.kamar ??
                                                            'belum ada kamar'}
                                                    </div>
                                                </TableCell>
                                            )}
                                            <TableCell className="max-w-72 whitespace-normal">
                                                <div className="font-medium">
                                                    {i.jenis_label}
                                                </div>
                                                <p className="text-xs text-muted-foreground">
                                                    {i.alasan}
                                                    {i.tujuan &&
                                                        ` · ke ${i.tujuan}`}
                                                    {i.penjemput &&
                                                        ` · dijemput ${i.penjemput}`}
                                                </p>
                                                {i.catatan_petugas && (
                                                    <p className="mt-1 text-xs">
                                                        <span className="text-muted-foreground">
                                                            Catatan petugas:
                                                        </span>{' '}
                                                        {i.catatan_petugas}
                                                    </p>
                                                )}
                                                <div className="mt-1">
                                                    <DialogBukti
                                                        nama={i.siswa.name}
                                                        url={i.bukti_url}
                                                    />
                                                </div>
                                            </TableCell>
                                            <TableCell className="text-xs">
                                                <div>
                                                    Mulai {formatWaktu(i.mulai)}
                                                </div>
                                                <div
                                                    className={
                                                        i.terlambat
                                                            ? 'font-medium text-red-600 dark:text-red-400'
                                                            : ''
                                                    }
                                                >
                                                    Kembali{' '}
                                                    {formatWaktu(
                                                        i.rencana_kembali,
                                                    )}
                                                </div>
                                                {i.keluar_at && (
                                                    <div className="text-muted-foreground">
                                                        Keluar{' '}
                                                        {formatWaktu(
                                                            i.keluar_at,
                                                        )}
                                                    </div>
                                                )}
                                                {i.kembali_at && (
                                                    <div className="text-muted-foreground">
                                                        Tiba{' '}
                                                        {formatWaktu(
                                                            i.kembali_at,
                                                        )}
                                                    </div>
                                                )}
                                            </TableCell>
                                            <TableCell>
                                                <div className="flex flex-col gap-1">
                                                    <StatusBadge
                                                        status={i.status}
                                                        label={i.status_label}
                                                    />
                                                    {i.terlambat && (
                                                        <StatusBadge
                                                            status="terlambat"
                                                            nada="bahaya"
                                                            label="Terlambat"
                                                        />
                                                    )}
                                                </div>
                                                <div className="mt-1 text-xs text-muted-foreground">
                                                    oleh {i.diajukan_oleh}
                                                    {i.diproses_oleh &&
                                                        ` · diproses ${i.diproses_oleh}`}
                                                </div>
                                            </TableCell>
                                            <TableCell>
                                                <div className="flex flex-wrap justify-end gap-1">
                                                    {i.bisa_ubah && (
                                                        <Button
                                                            size="sm"
                                                            variant="outline"
                                                            onClick={() =>
                                                                setDiubah(i)
                                                            }
                                                        >
                                                            <Pencil /> Ubah
                                                        </Button>
                                                    )}
                                                    {i.aksi.map((a) => (
                                                        <TombolAksi
                                                            key={a}
                                                            izin={i}
                                                            aksi={a}
                                                        />
                                                    ))}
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
                open={diubah !== null}
                onOpenChange={(b) => !b && setDiubah(null)}
            >
                {diubah && (
                    <DialogAjukan
                        key={diubah.id}
                        izin={diubah}
                        opsi={opsi}
                        petugas={petugas}
                        onClose={() => setDiubah(null)}
                    />
                )}
            </Dialog>

            <Dialog open={dispensasi} onOpenChange={setDispensasi}>
                {dispensasi && (
                    <DialogDispensasi
                        siswa={opsiSiswa}
                        onClose={() => setDispensasi(false)}
                    />
                )}
            </Dialog>

            <Dialog open={buka} onOpenChange={setBuka}>
                {buka && (
                    <DialogAjukan
                        opsi={opsi}
                        petugas={petugas}
                        onClose={() => setBuka(false)}
                    />
                )}
            </Dialog>
        </>
    );
}
