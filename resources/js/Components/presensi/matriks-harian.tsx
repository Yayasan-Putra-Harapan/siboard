import { Link } from '@inertiajs/react';
import { formatTanggal } from '@/lib/format';
import { rute } from '@/lib/rute';
import { cn } from '@/lib/utils';
import type { DataRekap, Kehadiran } from '@/types';

/** Warna kotak per status (sama dengan BadgeKehadiran, versi padat). */
const WARNA: Record<Kehadiran, string> = {
    tepat_waktu: 'bg-emerald-500',
    hadir: 'bg-emerald-500',
    terlambat: 'bg-amber-400',
    izin: 'bg-sky-400',
    sakit: 'bg-violet-400',
    alpa: 'bg-red-500',
    belum: 'border border-border bg-transparent',
};

const LABEL: Record<Kehadiran, string> = {
    tepat_waktu: 'Tepat waktu',
    hadir: 'Hadir',
    terlambat: 'Terlambat',
    izin: 'Izin',
    sakit: 'Sakit',
    alpa: 'Alpa',
    belum: 'Belum',
};

const LEGENDA: Kehadiran[] = [
    'tepat_waktu',
    'terlambat',
    'izin',
    'sakit',
    'alpa',
    'belum',
];

/**
 * Matriks tanggal × orang: satu kotak kecil per sesi wajib, berwarna sesuai status. Kotak dengan
 * titik putih = koreksi manual. Arahkan kursor untuk melihat nama sesi & status.
 */
export default function MatriksHarian({ rekap }: { rekap: DataRekap }) {
    return (
        <div className="flex flex-col gap-3">
            <div className="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-muted-foreground">
                {LEGENDA.map((k) => (
                    <span key={k} className="inline-flex items-center gap-1.5">
                        <span className={cn('size-2.5 rounded-sm', WARNA[k])} />
                        {LABEL[k]}
                    </span>
                ))}
                <span className="inline-flex items-center gap-1.5">
                    <span className="relative size-2.5 rounded-sm bg-emerald-500">
                        <span className="absolute inset-0 m-auto size-1 rounded-full bg-white" />
                    </span>
                    Koreksi manual
                </span>
                <span>
                    · kosong = tidak ada sesi wajib (libur / belum menghuni
                    kamar)
                </span>
            </div>

            <div className="overflow-x-auto rounded-md border">
                <table className="w-full border-collapse text-xs">
                    <thead>
                        <tr className="border-b bg-muted/40">
                            <th className="sticky left-0 z-10 min-w-48 bg-muted px-3 py-2 text-left font-medium">
                                Nama
                            </th>
                            {rekap.tanggal.map((t) => (
                                <th
                                    key={t.tanggal}
                                    className={cn(
                                        'min-w-9 px-1 py-1.5 text-center font-normal',
                                        t.akhir_pekan && 'bg-muted/60',
                                    )}
                                    title={formatTanggal(t.tanggal)}
                                >
                                    <div className="text-[10px] text-muted-foreground">
                                        {t.hari}
                                    </div>
                                    <div className="font-semibold tabular-nums">
                                        {t.tgl}
                                    </div>
                                </th>
                            ))}
                            <th className="px-3 py-2 text-right font-medium">
                                Hadir
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        {rekap.baris.map((b) => (
                            <tr
                                key={b.id}
                                className="border-b last:border-0 hover:bg-muted/30"
                            >
                                <td className="sticky left-0 z-10 bg-card px-3 py-1.5">
                                    <Link
                                        href={rute.profilSiswa(b.id)}
                                        className="font-medium hover:underline"
                                    >
                                        {b.name}
                                    </Link>
                                    {b.kamar && (
                                        <div className="truncate text-[10px] text-muted-foreground">
                                            {b.kamar}
                                        </div>
                                    )}
                                </td>
                                {rekap.tanggal.map((t) => {
                                    const sel = b.harian[t.tanggal] ?? [];
                                    return (
                                        <td
                                            key={t.tanggal}
                                            className={cn(
                                                'px-1 py-1.5 align-middle',
                                                t.akhir_pekan && 'bg-muted/30',
                                            )}
                                            title={
                                                sel.length === 0
                                                    ? undefined
                                                    : `${formatTanggal(t.tanggal)}\n${sel
                                                          .map(
                                                              (x) =>
                                                                  `${rekap.sesi[x.s] ?? 'Sesi'}: ${LABEL[x.k]}${x.m ? ' (manual)' : ''}`,
                                                          )
                                                          .join('\n')}`
                                            }
                                        >
                                            <div className="mx-auto grid w-fit grid-cols-3 gap-0.5">
                                                {sel.map((x, i) => (
                                                    <span
                                                        key={`${x.s}-${i}`}
                                                        className={cn(
                                                            'relative size-2.5 rounded-sm',
                                                            WARNA[x.k],
                                                        )}
                                                    >
                                                        {x.m && (
                                                            <span className="absolute inset-0 m-auto size-1 rounded-full bg-white" />
                                                        )}
                                                    </span>
                                                ))}
                                            </div>
                                        </td>
                                    );
                                })}
                                <td className="px-3 py-1.5 text-right font-semibold tabular-nums">
                                    {b.persen === null
                                        ? '–'
                                        : `${b.persen.toLocaleString('id-ID')}%`}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </div>
    );
}
