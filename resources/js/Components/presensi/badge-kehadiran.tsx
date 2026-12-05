import StatusBadge from '@/Components/status-badge';
import type { Kehadiran } from '@/types';

/** Warna status kehadiran (nilai "belum" bentrok dengan status pembinaan, jadi warnanya ditentukan di sini). */
const NADA = {
    tepat_waktu: 'sukses',
    hadir: 'sukses',
    terlambat: 'peringatan',
    izin: 'info',
    sakit: 'info',
    alpa: 'bahaya',
    belum: 'netral',
} as const satisfies Record<Kehadiran, string>;

export default function BadgeKehadiran({
    status,
    label,
    className,
}: {
    status: Kehadiran;
    label: string;
    className?: string;
}) {
    return (
        <StatusBadge
            status={status}
            label={label}
            nada={NADA[status]}
            className={className}
        />
    );
}
