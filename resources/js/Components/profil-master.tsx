import { Deferred } from '@inertiajs/react';
import { DatabaseZap } from 'lucide-react';
import type { ReactNode } from 'react';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/Components/ui/card';
import { Spinner } from '@/Components/ui/spinner';
import { formatTanggal } from '@/lib/format';
import type { ProfilMaster } from '@/types';

function Baris({ label, nilai }: { label: string; nilai: ReactNode }) {
    if (nilai === null || nilai === undefined || nilai === '') {
        return null;
    }

    return (
        <div className="grid grid-cols-[9rem_1fr] gap-2 py-1.5">
            <dt className="text-muted-foreground">{label}</dt>
            <dd className="min-w-0 break-words">{nilai}</dd>
        </div>
    );
}

function Telepon({ nomor }: { nomor: string }) {
    return (
        <a href={`tel:${nomor}`} className="hover:underline">
            {nomor}
        </a>
    );
}

function Bingkai({ children }: { children: ReactNode }) {
    return (
        <Card>
            <CardHeader>
                <CardTitle className="flex items-center gap-2 text-base">
                    <DatabaseZap className="size-4 text-sky-600" />
                    Data dari Master Data
                </CardTitle>
                <CardDescription>
                    Diambil langsung dari Master Data saat halaman dibuka, tidak
                    disimpan di SiBoard.
                </CardDescription>
            </CardHeader>
            <CardContent className="text-sm">{children}</CardContent>
        </Card>
    );
}

function Isi({ master }: { master: ProfilMaster | undefined }) {
    if (master === undefined || master.status === 'lokal') {
        return null;
    }

    const d = master.data;

    if (master.status !== 'ada' || d === null) {
        return (
            <Bingkai>
                <p className="text-muted-foreground">{master.pesan}</p>
            </Bingkai>
        );
    }

    const lahir = [
        d.tempat_lahir,
        d.tanggal_lahir ? formatTanggal(d.tanggal_lahir) : null,
    ]
        .filter(Boolean)
        .join(', ');
    const ortu = d.orang_tua;

    return (
        <Bingkai>
            <dl className="divide-y">
                <Baris label="Unit" nilai={d.unit} />
                <Baris
                    label="Peran di Master Data"
                    nilai={d.peran.length > 0 ? d.peran.join(', ') : null}
                />
                <Baris
                    label="Nomor HP"
                    nilai={d.no_hp && <Telepon nomor={d.no_hp} />}
                />
                <Baris label="Email" nilai={d.email} />
                <Baris label="Tempat, tgl lahir" nilai={lahir} />
                <Baris label="Angkatan" nilai={d.angkatan} />
                <Baris
                    label="Status kepegawaian"
                    nilai={d.status_kepegawaian}
                />
            </dl>
            {ortu && (
                <>
                    <h3 className="mt-4 mb-1 font-medium">Orang tua / wali</h3>
                    <dl className="divide-y">
                        <Baris label="Ayah" nilai={ortu.nama_ayah} />
                        <Baris label="Ibu" nilai={ortu.nama_ibu} />
                        <Baris
                            label={
                                ortu.hubungan_wali
                                    ? `Wali (${ortu.hubungan_wali})`
                                    : 'Wali'
                            }
                            nilai={ortu.nama_wali}
                        />
                        <Baris
                            label="Telepon"
                            nilai={
                                ortu.telepon && <Telepon nomor={ortu.telepon} />
                            }
                        />
                    </dl>
                </>
            )}
        </Bingkai>
    );
}

/**
 * Kartu detail akun dari Master Data. `master` adalah deferred prop: dimuat setelah halaman tampil,
 * jadi halaman tidak menunggu Master Data (dan tetap jalan bila Master Data mati).
 */
export default function KartuProfilMaster({
    master,
}: {
    master: ProfilMaster | undefined;
}) {
    return (
        <Deferred
            data="master"
            fallback={
                <Bingkai>
                    <div className="flex items-center gap-2 text-muted-foreground">
                        <Spinner /> Memuat dari Master Data...
                    </div>
                </Bingkai>
            }
        >
            <Isi master={master} />
        </Deferred>
    );
}
