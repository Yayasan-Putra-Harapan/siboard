import type { ReactNode } from 'react';
import PageHeader from '@/Components/page-header';
import KartuProfilMaster from '@/Components/profil-master';
import StatusBadge from '@/Components/status-badge';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/Components/ui/card';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/Components/ui/table';
import { formatTanggal, formatWaktu, jenisKelaminLabel } from '@/lib/format';
import { Head, Link } from '@inertiajs/react';
import { rute } from '@/lib/rute';
import type { ProfilMaster } from '@/types';

type Props = {
    siswa: {
        id: number;
        name: string;
        nomor_induk: string | null;
        jenis_kelamin: string | null;
        is_active: boolean;
    };
    kamar: {
        id: number;
        gedung: string;
        nama: string;
        no_kasur: string | null;
        sejak: string;
    } | null;
    riwayatKamar: {
        id: number;
        kamar: string;
        tanggal_masuk: string;
        tanggal_keluar: string | null;
        alasan_keluar: string | null;
    }[];
    ringkasan: {
        total_poin: number;
        jumlah_pelanggaran: number;
        izin_bulan_ini: number;
        kunjungan: number;
    };
    izin: {
        id: number;
        jenis_label: string;
        alasan: string;
        mulai: string;
        rencana_kembali: string;
        status: string;
        status_label: string;
        terlambat: boolean;
    }[];
    pelanggaran: {
        id: number;
        tanggal: string;
        kategori: string;
        tingkat: string;
        tingkat_label: string;
        poin: number;
        status_pembinaan: string;
        status_pembinaan_label: string;
    }[];
    kesehatan: {
        id: number;
        tanggal: string;
        keluhan: string;
        tindakan: string | null;
        status: string;
        status_label: string;
    }[];
    kunjungan: {
        id: number;
        jadwal: string;
        nama_pengunjung: string;
        hubungan: string;
        status: string;
        status_label: string;
    }[];
    dilihatSiswaSendiri: boolean;
    /** Deferred prop: detail dari API Master Data (unit, kontak, orang tua/wali). */
    master: ProfilMaster | undefined;
};

function Angka({ label, nilai }: { label: string; nilai: number | string }) {
    return (
        <div className="rounded-lg border p-4">
            <div className="text-xs text-muted-foreground">{label}</div>
            <div className="mt-1 text-2xl font-semibold tabular-nums">
                {nilai}
            </div>
        </div>
    );
}

function Bagian({
    judul,
    deskripsi,
    kosong,
    children,
}: {
    judul: string;
    deskripsi?: string;
    kosong: boolean;
    children: ReactNode;
}) {
    return (
        <Card>
            <CardHeader>
                <CardTitle className="text-base">{judul}</CardTitle>
                {deskripsi && <CardDescription>{deskripsi}</CardDescription>}
            </CardHeader>
            <CardContent>
                {kosong ? (
                    <p className="text-sm text-muted-foreground">
                        Belum ada data.
                    </p>
                ) : (
                    children
                )}
            </CardContent>
        </Card>
    );
}

function TampilanProfil({
    siswa,
    kamar,
    riwayatKamar,
    ringkasan,
    izin,
    pelanggaran,
    kesehatan,
    kunjungan,
    dilihatSiswaSendiri,
    master,
}: Props) {
    return (
        <>
            <Head title={siswa.name} />
            <div className="flex flex-1 flex-col gap-6">
                <PageHeader
                    title={
                        dilihatSiswaSendiri ? 'Profil Asrama Saya' : siswa.name
                    }
                    description={
                        <>
                            {dilihatSiswaSendiri && `${siswa.name} · `}
                            NIS {siswa.nomor_induk ?? '-'} ·{' '}
                            {jenisKelaminLabel(siswa.jenis_kelamin)}
                            {!siswa.is_active && ' · akun nonaktif'}
                        </>
                    }
                />

                <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                    <div className="rounded-lg border p-4 sm:col-span-2 lg:col-span-1">
                        <div className="text-xs text-muted-foreground">
                            Kamar
                        </div>
                        {kamar ? (
                            <>
                                <div className="mt-1 font-semibold">
                                    {dilihatSiswaSendiri ? (
                                        `${kamar.gedung} · ${kamar.nama}`
                                    ) : (
                                        <Link
                                            href={rute.detailKamar(kamar.id)}
                                            className="hover:underline"
                                        >
                                            {kamar.gedung} · {kamar.nama}
                                        </Link>
                                    )}
                                </div>
                                <div className="text-xs text-muted-foreground">
                                    Kasur {kamar.no_kasur ?? '-'} · sejak{' '}
                                    {formatTanggal(kamar.sejak)}
                                </div>
                            </>
                        ) : (
                            <div className="mt-1 font-semibold text-muted-foreground">
                                Belum ditempatkan
                            </div>
                        )}
                    </div>
                    <Angka
                        label="Total poin pelanggaran"
                        nilai={ringkasan.total_poin}
                    />
                    <Angka
                        label="Jumlah pelanggaran"
                        nilai={ringkasan.jumlah_pelanggaran}
                    />
                    <Angka
                        label="Izin bulan ini"
                        nilai={ringkasan.izin_bulan_ini}
                    />
                    <Angka label="Kunjungan" nilai={ringkasan.kunjungan} />
                </div>

                <div className="grid gap-4 xl:grid-cols-2">
                    <KartuProfilMaster master={master} />

                    <Bagian
                        judul="Pelanggaran"
                        deskripsi="20 catatan terakhir"
                        kosong={pelanggaran.length === 0}
                    >
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Tanggal</TableHead>
                                    <TableHead>Pelanggaran</TableHead>
                                    <TableHead className="text-right">
                                        Poin
                                    </TableHead>
                                    <TableHead>Pembinaan</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {pelanggaran.map((p) => (
                                    <TableRow key={p.id}>
                                        <TableCell>
                                            {formatTanggal(p.tanggal)}
                                        </TableCell>
                                        <TableCell className="whitespace-normal">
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
                                                    status={p.tingkat}
                                                    label={p.tingkat_label}
                                                />
                                            </div>
                                        </TableCell>
                                        <TableCell className="text-right tabular-nums">
                                            +{p.poin}
                                        </TableCell>
                                        <TableCell>
                                            <StatusBadge
                                                status={p.status_pembinaan}
                                                label={p.status_pembinaan_label}
                                            />
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </Bagian>

                    <Bagian
                        judul="Perizinan"
                        deskripsi="10 izin terakhir"
                        kosong={izin.length === 0}
                    >
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Izin</TableHead>
                                    <TableHead>Waktu</TableHead>
                                    <TableHead>Status</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {izin.map((i) => (
                                    <TableRow key={i.id} className="align-top">
                                        <TableCell className="max-w-56 whitespace-normal">
                                            <div className="font-medium">
                                                {i.jenis_label}
                                            </div>
                                            <div className="text-xs text-muted-foreground">
                                                {i.alasan}
                                            </div>
                                        </TableCell>
                                        <TableCell className="text-xs">
                                            {formatWaktu(i.mulai)}
                                            <div className="text-muted-foreground">
                                                s.d.{' '}
                                                {formatWaktu(i.rencana_kembali)}
                                            </div>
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
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </Bagian>

                    <Bagian
                        judul="Kesehatan"
                        deskripsi="10 catatan terakhir"
                        kosong={kesehatan.length === 0}
                    >
                        <ul className="divide-y text-sm">
                            {kesehatan.map((k) => (
                                <li
                                    key={k.id}
                                    className="flex items-start justify-between gap-3 py-2"
                                >
                                    <div>
                                        <div>{k.keluhan}</div>
                                        <div className="text-xs text-muted-foreground">
                                            {formatWaktu(k.tanggal)}
                                            {k.tindakan && ` · ${k.tindakan}`}
                                        </div>
                                    </div>
                                    <StatusBadge
                                        status={k.status}
                                        label={k.status_label}
                                    />
                                </li>
                            ))}
                        </ul>
                    </Bagian>

                    <Bagian
                        judul="Kunjungan"
                        deskripsi="10 kunjungan terakhir"
                        kosong={kunjungan.length === 0}
                    >
                        <ul className="divide-y text-sm">
                            {kunjungan.map((k) => (
                                <li
                                    key={k.id}
                                    className="flex items-start justify-between gap-3 py-2"
                                >
                                    <div>
                                        <div>
                                            {k.nama_pengunjung}{' '}
                                            <span className="text-muted-foreground">
                                                ({k.hubungan})
                                            </span>
                                        </div>
                                        <div className="text-xs text-muted-foreground">
                                            {formatWaktu(k.jadwal)}
                                        </div>
                                    </div>
                                    <StatusBadge
                                        status={k.status}
                                        label={k.status_label}
                                    />
                                </li>
                            ))}
                        </ul>
                    </Bagian>

                    <Bagian
                        judul="Riwayat kamar"
                        kosong={riwayatKamar.length === 0}
                    >
                        <ul className="divide-y text-sm">
                            {riwayatKamar.map((r) => (
                                <li
                                    key={r.id}
                                    className="flex items-start justify-between gap-3 py-2"
                                >
                                    <div>
                                        <div>{r.kamar}</div>
                                        {r.alasan_keluar && (
                                            <div className="text-xs text-muted-foreground">
                                                {r.alasan_keluar}
                                            </div>
                                        )}
                                    </div>
                                    <div className="shrink-0 text-right text-xs text-muted-foreground">
                                        {formatTanggal(r.tanggal_masuk)} –{' '}
                                        {r.tanggal_keluar
                                            ? formatTanggal(r.tanggal_keluar)
                                            : 'sekarang'}
                                    </div>
                                </li>
                            ))}
                        </ul>
                    </Bagian>
                </div>
            </div>
        </>
    );
}

type ProfilApi = Omit<
    Props,
    'riwayatKamar' | 'dilihatSiswaSendiri' | 'master'
> & {
    riwayat_kamar: Props['riwayatKamar'];
    dilihat_siswa_sendiri: boolean;
};

export default function ProfilSiswa({
    profil,
    master,
}: {
    profil: ProfilApi;
    master?: ProfilMaster;
}) {
    const {
        riwayat_kamar: riwayatKamar,
        dilihat_siswa_sendiri: dilihatSiswaSendiri,
        ...lainnya
    } = profil;

    return (
        <TampilanProfil
            {...lainnya}
            riwayatKamar={riwayatKamar}
            dilihatSiswaSendiri={dilihatSiswaSendiri}
            master={master}
        />
    );
}
