import { Head, Link } from '@inertiajs/react';
import { FileDown, ShieldAlert } from 'lucide-react';
import { useState } from 'react';
import FormField from '@/Components/form-field';
import KotakCari from '@/Components/kotak-cari';
import Kosong from '@/Components/kosong';
import PageHeader from '@/Components/page-header';
import MatriksHarian from '@/Components/presensi/matriks-harian';
import Pilihan from '@/Components/pilihan';
import { Button } from '@/Components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/Components/ui/dialog';
import { Input } from '@/Components/ui/input';
import { ToggleGroup, ToggleGroupItem } from '@/Components/ui/toggle-group';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/Components/ui/table';
import { useFilter } from '@/hooks/use-filter';
import { hariIni } from '@/lib/format';
import { rute } from '@/lib/rute';
import { cn } from '@/lib/utils';
import type { BarisRekap, DataRekap } from '@/types';

const URUT = [
    { value: 'persen', label: 'Kehadiran terendah' },
    { value: 'alpa', label: 'Alpa terbanyak' },
    { value: 'nama', label: 'Nama' },
];

function warnaPersen(persen: number | null) {
    if (persen === null) return 'text-muted-foreground';
    if (persen < 75) return 'text-red-600 dark:text-red-400';
    if (persen < 90) return 'text-amber-600 dark:text-amber-400';
    return 'text-emerald-600 dark:text-emerald-400';
}

function Angka({
    judul,
    nilai,
    ket,
}: {
    judul: string;
    nilai: string;
    ket?: string;
}) {
    return (
        <div className="rounded-lg border px-4 py-3">
            <div className="text-xs text-muted-foreground">{judul}</div>
            <div className="text-2xl font-bold tabular-nums">{nilai}</div>
            {ket && <div className="text-xs text-muted-foreground">{ket}</div>}
        </div>
    );
}

function DaftarAlpa({ b }: { b: BarisRekap }) {
    return (
        <Dialog>
            <DialogTrigger asChild>
                <button
                    type="button"
                    className="font-medium text-red-600 tabular-nums underline-offset-2 hover:underline dark:text-red-400"
                >
                    {b.jumlah.alpa}
                </button>
            </DialogTrigger>
            <DialogContent className="max-h-[80vh] overflow-y-auto sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Alpa {b.name}</DialogTitle>
                    <DialogDescription>
                        Sesi wajib tanpa presensi, izin, atau koreksi.
                    </DialogDescription>
                </DialogHeader>
                <ul className="divide-y rounded-md border text-sm">
                    {b.alpa.map((a) => (
                        <li key={a} className="px-3 py-1.5">
                            {a}
                        </li>
                    ))}
                </ul>
            </DialogContent>
        </Dialog>
    );
}

export default function HalamanRekap({ rekap }: { rekap: DataRekap }) {
    const { filter, terapkan } = useFilter({
        dari: '',
        sampai: '',
        gedung_id: '',
        q: '',
        urut: '',
    });
    const f = rekap.filter;
    const [tampilan, setTampilan] = useState<'ringkasan' | 'matriks'>(
        'ringkasan',
    );
    const { ringkasan } = rekap;
    const query = new URLSearchParams(
        Object.entries({ ...filter, dari: f.dari, sampai: f.sampai }).filter(
            ([, v]) => v !== '',
        ),
    ).toString();

    const catatPelanggaran = (b: BarisRekap) =>
        `${rute.pelanggaran}?${new URLSearchParams({
            catat: String(b.id),
            deskripsi: `Tidak mengikuti sesi presensi (${f.label}): ${b.alpa.slice(0, 10).join(', ')}${b.alpa.length > 10 ? ', …' : ''}`,
        }).toString()}`;

    return (
        <>
            <Head title="Rekap Presensi" />
            <div className="flex flex-col gap-4 rounded-xl border bg-card p-6 text-card-foreground shadow-xs">
                <PageHeader
                    title="Rekap Presensi"
                    description={`${f.label} · persentase = hadir ÷ (sesi wajib − izin − sakit)`}
                    actions={
                        <Button asChild variant="outline">
                            <a href={`${rute.eksporRekapPresensi}?${query}`}>
                                <FileDown /> Ekspor CSV
                            </a>
                        </Button>
                    }
                />

                <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-6">
                    <FormField label="Dari" htmlFor="dari">
                        <Input
                            id="dari"
                            type="date"
                            value={f.dari}
                            max={hariIni()}
                            onChange={(e) =>
                                e.target.value &&
                                terapkan({ dari: e.target.value })
                            }
                        />
                    </FormField>
                    <FormField
                        label="Sampai"
                        htmlFor="sampai"
                        hint="Maks. 31 hari"
                    >
                        <Input
                            id="sampai"
                            type="date"
                            value={f.sampai}
                            max={hariIni()}
                            onChange={(e) =>
                                e.target.value &&
                                terapkan({ sampai: e.target.value })
                            }
                        />
                    </FormField>
                    <FormField label="Gedung">
                        <Pilihan
                            opsi={rekap.opsi.gedung}
                            value={f.gedung_id}
                            kosongLabel="Semua gedung"
                            onChange={(v) => terapkan({ gedung_id: v })}
                        />
                    </FormField>
                    <FormField label="Urutkan">
                        <Pilihan
                            opsi={URUT}
                            value={f.urut}
                            onChange={(v) => terapkan({ urut: v })}
                        />
                    </FormField>
                    <FormField label="Cari">
                        <KotakCari
                            nilai={f.q}
                            onCari={(q) => terapkan({ q })}
                            placeholder="Nama / nomor induk"
                            className="sm:w-full"
                        />
                    </FormField>
                </div>

                <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <Angka
                        judul="Rata-rata kehadiran"
                        nilai={
                            ringkasan.persen === null
                                ? '–'
                                : `${ringkasan.persen.toLocaleString('id-ID')}%`
                        }
                        ket={`${ringkasan.hadir} hadir dari ${ringkasan.wajib} sesi wajib`}
                    />
                    <Angka judul="Orang" nilai={String(ringkasan.orang)} />
                    <Angka
                        judul="Izin / sakit"
                        nilai={`${ringkasan.jumlah.izin} / ${ringkasan.jumlah.sakit}`}
                    />
                    <Angka
                        judul="Alpa"
                        nilai={String(ringkasan.jumlah.alpa)}
                        ket={`Terlambat ${ringkasan.jumlah.terlambat}`}
                    />
                </div>

                <ToggleGroup
                    type="single"
                    variant="outline"
                    size="sm"
                    className="w-fit"
                    value={tampilan}
                    onValueChange={(v) =>
                        v && setTampilan(v as 'ringkasan' | 'matriks')
                    }
                >
                    <ToggleGroupItem value="ringkasan" className="px-3">
                        Ringkasan per orang
                    </ToggleGroupItem>
                    <ToggleGroupItem value="matriks" className="px-3">
                        Matriks harian
                    </ToggleGroupItem>
                </ToggleGroup>

                {rekap.baris.length > 0 && tampilan === 'matriks' ? (
                    <MatriksHarian rekap={rekap} />
                ) : rekap.baris.length === 0 ? (
                    <Kosong>
                        Tidak ada sesi wajib pada periode & saringan ini.
                    </Kosong>
                ) : (
                    <div className="overflow-hidden rounded-md border">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Nama</TableHead>
                                    <TableHead className="text-right">
                                        Wajib
                                    </TableHead>
                                    <TableHead className="text-right">
                                        Tepat
                                    </TableHead>
                                    <TableHead className="text-right">
                                        Terlambat
                                    </TableHead>
                                    <TableHead className="text-right">
                                        Izin
                                    </TableHead>
                                    <TableHead className="text-right">
                                        Sakit
                                    </TableHead>
                                    <TableHead className="text-right">
                                        Alpa
                                    </TableHead>
                                    <TableHead className="text-right">
                                        Hadir
                                    </TableHead>
                                    <TableHead className="w-40" />
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {rekap.baris.map((b) => (
                                    <TableRow key={b.id}>
                                        <TableCell className="whitespace-normal">
                                            <div className="font-medium">
                                                <Link
                                                    href={rute.profilSiswa(
                                                        b.id,
                                                    )}
                                                    className="hover:underline"
                                                >
                                                    {b.name}
                                                </Link>
                                            </div>
                                            <div className="text-xs text-muted-foreground">
                                                {[b.nomor_induk, b.kamar]
                                                    .filter(Boolean)
                                                    .join(' · ')}
                                                {b.manual > 0 &&
                                                    ` · ${b.manual} koreksi manual`}
                                            </div>
                                        </TableCell>
                                        <TableCell className="text-right tabular-nums">
                                            {b.wajib}
                                        </TableCell>
                                        <TableCell className="text-right tabular-nums">
                                            {b.jumlah.tepat_waktu +
                                                b.jumlah.hadir}
                                        </TableCell>
                                        <TableCell className="text-right tabular-nums">
                                            {b.jumlah.terlambat}
                                        </TableCell>
                                        <TableCell className="text-right tabular-nums">
                                            {b.jumlah.izin}
                                        </TableCell>
                                        <TableCell className="text-right tabular-nums">
                                            {b.jumlah.sakit}
                                        </TableCell>
                                        <TableCell className="text-right">
                                            {b.jumlah.alpa > 0 ? (
                                                <DaftarAlpa b={b} />
                                            ) : (
                                                <span className="text-muted-foreground tabular-nums">
                                                    0
                                                </span>
                                            )}
                                        </TableCell>
                                        <TableCell
                                            className={cn(
                                                'text-right font-semibold tabular-nums',
                                                warnaPersen(b.persen),
                                            )}
                                        >
                                            {b.persen === null
                                                ? '–'
                                                : `${b.persen.toLocaleString('id-ID')}%`}
                                        </TableCell>
                                        <TableCell className="text-right">
                                            {b.jumlah.alpa > 0 && (
                                                <Button
                                                    asChild
                                                    size="sm"
                                                    variant="outline"
                                                >
                                                    <Link
                                                        href={catatPelanggaran(
                                                            b,
                                                        )}
                                                    >
                                                        <ShieldAlert /> Catat
                                                        pelanggaran
                                                    </Link>
                                                </Button>
                                            )}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </div>
                )}
            </div>
        </>
    );
}
