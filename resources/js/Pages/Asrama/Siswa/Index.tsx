import KotakCari from '@/Components/kotak-cari';
import PageHeader from '@/Components/page-header';
import DaftarApi from '@/Components/daftar-api';
import Pilihan from '@/Components/pilihan';
import StatusBadge from '@/Components/status-badge';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/Components/ui/table';
import { useFilter } from '@/hooks/use-filter';
import { jenisKelaminLabel } from '@/lib/format';
import type { Opsi, Paginated, RingkasSiswa } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { rute } from '@/lib/rute';

type Siswa = RingkasSiswa & {
    jenis_kelamin: string | null;
    is_active: boolean;
    total_poin: number;
    sedang_keluar: boolean;
    sedang_sakit: boolean;
};

const OPSI_KONDISI: Opsi[] = [
    { value: 'semua', label: 'Semua kondisi' },
    { value: 'belum-kamar', label: 'Belum punya kamar' },
    { value: 'sedang-keluar', label: 'Sedang keluar (izin)' },
    { value: 'sakit', label: 'Sedang sakit' },
];

export default function MonitoringSiswa({
    siswa,
    opsiGedung,
}: {
    siswa: Paginated<Siswa>;
    opsiGedung: Opsi[];
}) {
    const { filter, terapkan, keHalaman } = useFilter({
        q: '',
        gedung: '',
        kondisi: 'semua',
    });
    const daftar = siswa;

    return (
        <>
            <Head title="Monitoring Siswa" />
            <div className="flex flex-col gap-4 rounded-xl border bg-card p-6 text-card-foreground shadow-xs">
                <PageHeader
                    title="Monitoring Siswa"
                    description="Kondisi terkini siswa asrama. Klik nama untuk melihat profil lengkap."
                />

                <div className="flex flex-col gap-2 sm:flex-row">
                    <KotakCari
                        nilai={filter.q}
                        onCari={(q) => terapkan({ q })}
                        placeholder="Cari nama / NIS…"
                    />
                    {opsiGedung.length > 1 && (
                        <Pilihan
                            className="sm:w-52"
                            opsi={opsiGedung}
                            value={filter.gedung}
                            onChange={(gedung) => terapkan({ gedung })}
                            kosongLabel="Semua gedung"
                        />
                    )}
                    <Pilihan
                        className="sm:w-56"
                        opsi={OPSI_KONDISI}
                        value={filter.kondisi}
                        onChange={(kondisi) => terapkan({ kondisi })}
                    />
                </div>

                <DaftarApi
                    hasil={daftar}
                    kosong="Tidak ada siswa yang cocok."
                    onHalaman={keHalaman}
                >
                    {(data) => (
                        <div className="overflow-hidden rounded-md border">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Siswa</TableHead>
                                        <TableHead>Jenis kelamin</TableHead>
                                        <TableHead>Kamar</TableHead>
                                        <TableHead className="text-right">
                                            Poin
                                        </TableHead>
                                        <TableHead>Kondisi</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {data.map((s) => (
                                        <TableRow key={s.id}>
                                            <TableCell>
                                                <Link
                                                    href={rute.profilSiswa(
                                                        s.id,
                                                    )}
                                                    className="font-medium hover:underline"
                                                >
                                                    {s.name}
                                                </Link>
                                                <div className="text-xs text-muted-foreground">
                                                    {s.nomor_induk ?? '-'}
                                                </div>
                                            </TableCell>
                                            <TableCell>
                                                {jenisKelaminLabel(
                                                    s.jenis_kelamin,
                                                )}
                                            </TableCell>
                                            <TableCell>
                                                {s.kamar ?? (
                                                    <span className="text-muted-foreground">
                                                        Belum ditempatkan
                                                    </span>
                                                )}
                                            </TableCell>
                                            <TableCell className="text-right font-medium tabular-nums">
                                                {s.total_poin}
                                            </TableCell>
                                            <TableCell>
                                                <div className="flex flex-wrap gap-1">
                                                    {!s.is_active && (
                                                        <StatusBadge
                                                            status="nonaktif"
                                                            label="Akun nonaktif"
                                                        />
                                                    )}
                                                    {s.sedang_keluar && (
                                                        <StatusBadge
                                                            status="keluar"
                                                            label="Sedang keluar"
                                                        />
                                                    )}
                                                    {s.sedang_sakit && (
                                                        <StatusBadge
                                                            status="istirahat"
                                                            label="Sakit"
                                                        />
                                                    )}
                                                    {s.is_active &&
                                                        !s.sedang_keluar &&
                                                        !s.sedang_sakit && (
                                                            <span className="text-xs text-muted-foreground">
                                                                Di asrama
                                                            </span>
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
        </>
    );
}
