import { useMemo, useState } from 'react';
import FormField from '@/Components/form-field';
import InputError from '@/Components/input-error';
import InputBukti from '@/Components/izin/input-bukti';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import {
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/Components/ui/dialog';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Spinner } from '@/Components/ui/spinner';
import { useForm } from '@/hooks/use-form';
import { endpoint } from '@/lib/endpoint';
import { sekarang } from '@/lib/format';
import type { Opsi } from '@/types';

/**
 * Dispensasi massal untuk kegiatan resmi (lomba, study tour): satu kegiatan, satu foto surat
 * tugas, banyak siswa. Langsung disetujui; sesi presensi selama kegiatan tercatat "izin".
 */
export default function DialogDispensasi({
    siswa,
    onClose,
}: {
    siswa: Opsi[];
    onClose: () => void;
}) {
    const [cari, setCari] = useState('');
    const form = useForm({
        siswa_ids: [] as number[],
        alasan: '',
        tujuan: '',
        mulai: sekarang(),
        rencana_kembali: sekarang(8),
        bukti: null as File | null,
    });
    const { data, setData } = form;

    const terlihat = useMemo(() => {
        const kata = cari.trim().toLowerCase();
        return kata === ''
            ? siswa
            : siswa.filter((s) => s.label.toLowerCase().includes(kata));
    }, [siswa, cari]);
    const dipilih = new Set(data.siswa_ids);
    const semuaTerlihatDipilih =
        terlihat.length > 0 &&
        terlihat.every((s) => dipilih.has(Number(s.value)));

    const ubah = (id: number, pilih: boolean) =>
        setData(
            'siswa_ids',
            pilih
                ? [...data.siswa_ids, id]
                : data.siswa_ids.filter((x) => x !== id),
        );
    const pilihTerlihat = (pilih: boolean) => {
        const id = terlihat.map((s) => Number(s.value));
        setData(
            'siswa_ids',
            pilih
                ? [...new Set([...data.siswa_ids, ...id])]
                : data.siswa_ids.filter((x) => !id.includes(x)),
        );
    };

    const galatSiswa =
        form.errors.siswa_ids ??
        Object.entries(form.errors).find(([k]) =>
            k.startsWith('siswa_ids.'),
        )?.[1];

    return (
        <DialogContent className="max-h-[92vh] overflow-y-auto sm:max-w-2xl">
            <DialogHeader>
                <DialogTitle>Dispensasi kegiatan</DialogTitle>
                <DialogDescription>
                    Untuk kegiatan resmi (lomba, study tour, tugas sekolah).
                    Langsung disetujui untuk semua siswa terpilih, dan sesi
                    presensi selama kegiatan tercatat izin.
                </DialogDescription>
            </DialogHeader>
            <form
                className="grid gap-4 sm:grid-cols-2"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.submit(endpoint.izin.dispensasi(), {
                        onSuccess: onClose,
                    });
                }}
            >
                <FormField
                    label="Nama kegiatan"
                    htmlFor="alasan"
                    error={form.errors.alasan}
                    className="sm:col-span-2"
                >
                    <Input
                        id="alasan"
                        required
                        value={data.alasan}
                        placeholder="mis. Lomba MTQ tingkat kabupaten"
                        onChange={(e) => setData('alasan', e.target.value)}
                    />
                </FormField>
                <FormField
                    label="Tempat"
                    htmlFor="tujuan"
                    error={form.errors.tujuan}
                    className="sm:col-span-2"
                >
                    <Input
                        id="tujuan"
                        required
                        value={data.tujuan}
                        placeholder="mis. Pendopo Kabupaten Banyumas"
                        onChange={(e) => setData('tujuan', e.target.value)}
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
                        required
                        value={data.mulai}
                        onChange={(e) => setData('mulai', e.target.value)}
                    />
                </FormField>
                <FormField
                    label="Selesai"
                    htmlFor="rencana_kembali"
                    error={form.errors.rencana_kembali}
                >
                    <Input
                        id="rencana_kembali"
                        type="datetime-local"
                        required
                        value={data.rencana_kembali}
                        onChange={(e) =>
                            setData('rencana_kembali', e.target.value)
                        }
                    />
                </FormField>

                <div className="grid gap-2 sm:col-span-2">
                    <div className="flex flex-wrap items-baseline justify-between gap-2">
                        <Label>Siswa yang ikut</Label>
                        <span className="text-xs text-muted-foreground tabular-nums">
                            {data.siswa_ids.length} dipilih
                        </span>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <Input
                            value={cari}
                            onChange={(e) => setCari(e.target.value)}
                            placeholder="Cari nama / NISN…"
                            aria-label="Cari siswa"
                            className="max-w-64"
                        />
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={() => pilihTerlihat(!semuaTerlihatDipilih)}
                            disabled={terlihat.length === 0}
                        >
                            {semuaTerlihatDipilih
                                ? 'Batalkan pilihan'
                                : 'Pilih semua'}
                            {cari && ` (${terlihat.length})`}
                        </Button>
                    </div>
                    <div className="grid max-h-56 gap-0.5 overflow-y-auto rounded-md border p-2 sm:grid-cols-2">
                        {terlihat.length === 0 ? (
                            <p className="p-2 text-sm text-muted-foreground">
                                Tidak ada siswa yang cocok.
                            </p>
                        ) : (
                            terlihat.map((s) => {
                                const id = Number(s.value);
                                return (
                                    <label
                                        key={s.value}
                                        htmlFor={`siswa-${s.value}`}
                                        className="flex cursor-pointer items-center gap-2 rounded px-2 py-1 text-sm hover:bg-muted"
                                    >
                                        <Checkbox
                                            id={`siswa-${s.value}`}
                                            checked={dipilih.has(id)}
                                            onCheckedChange={(v) =>
                                                ubah(id, v === true)
                                            }
                                        />
                                        <span className="truncate">
                                            {s.label}
                                        </span>
                                    </label>
                                );
                            })
                        )}
                    </div>
                    <p className="text-xs text-muted-foreground">
                        Siswa yang masih punya izin belum selesai akan dilewati
                        dan disebutkan setelah disimpan.
                    </p>
                    <InputError message={galatSiswa} />
                </div>

                <InputBukti
                    file={data.bukti}
                    onChange={(f) => setData('bukti', f)}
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
                            form.processing || data.siswa_ids.length === 0
                        }
                    >
                        {form.processing && <Spinner />} Catat dispensasi
                        {data.siswa_ids.length > 0 &&
                            ` (${data.siswa_ids.length})`}
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    );
}
