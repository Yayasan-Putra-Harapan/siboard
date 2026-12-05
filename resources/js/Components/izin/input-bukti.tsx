import { ImagePlus, X } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import FormField from '@/Components/form-field';
import { Button } from '@/Components/ui/button';
import { Spinner } from '@/Components/ui/spinner';
import { perkecilFoto } from '@/lib/foto';
import { cn } from '@/lib/utils';

/** Isian foto bukti izin (wajib): kamera atau galeri, diperkecil di browser, dengan pratinjau. */
export default function InputBukti({
    file,
    onChange,
    error,
    className,
    fotoLama,
}: {
    file: File | null;
    onChange: (file: File | null) => void;
    error?: string;
    className?: string;
    /** URL foto yang sudah tersimpan (mode ubah): boleh tidak memilih foto baru. */
    fotoLama?: string | null;
}) {
    const [memproses, setMemproses] = useState(false);
    const pratinjau = useMemo(
        () => (file ? URL.createObjectURL(file) : null),
        [file],
    );

    // Lepaskan URL sementara saat foto diganti atau form ditutup.
    useEffect(
        () => () => {
            if (pratinjau) URL.revokeObjectURL(pratinjau);
        },
        [pratinjau],
    );

    const pilih = async (e: React.ChangeEvent<HTMLInputElement>) => {
        const dipilih = e.target.files?.[0];
        e.target.value = ''; // supaya file yang sama bisa dipilih lagi
        if (!dipilih) return;
        setMemproses(true);
        onChange(await perkecilFoto(dipilih));
        setMemproses(false);
    };

    return (
        <FormField
            label={fotoLama ? 'Foto bukti' : 'Foto bukti (wajib)'}
            htmlFor="bukti"
            error={error}
            className={className}
        >
            {fotoLama && !file && (
                <div className="flex items-center gap-3 rounded-md border p-2">
                    <img
                        src={fotoLama}
                        alt="Foto bukti saat ini"
                        className="size-16 shrink-0 rounded object-cover"
                    />
                    <p className="text-xs text-muted-foreground">
                        Foto ini tetap dipakai kalau kamu tidak memilih foto
                        baru.
                    </p>
                </div>
            )}
            {file && pratinjau ? (
                <div className="flex items-center gap-3 rounded-md border p-2">
                    <img
                        src={pratinjau}
                        alt="Pratinjau bukti"
                        className="size-16 shrink-0 rounded object-cover"
                    />
                    <div className="min-w-0 flex-1 text-sm">
                        <p className="truncate font-medium">{file.name}</p>
                        <p className="text-xs text-muted-foreground tabular-nums">
                            {Math.max(1, Math.round(file.size / 1024))} KB
                        </p>
                    </div>
                    <Button
                        type="button"
                        size="icon"
                        variant="ghost"
                        aria-label="Hapus foto"
                        onClick={() => onChange(null)}
                    >
                        <X />
                    </Button>
                </div>
            ) : (
                <label
                    htmlFor="bukti"
                    className={cn(
                        'flex cursor-pointer flex-col items-center gap-1 rounded-md border border-dashed px-3 py-5 text-center hover:bg-muted/60',
                        error && 'border-destructive',
                    )}
                >
                    {memproses ? (
                        <Spinner />
                    ) : (
                        <ImagePlus className="size-5 text-muted-foreground" />
                    )}
                    <span className="text-sm font-medium">
                        {fotoLama
                            ? 'Ganti foto'
                            : 'Ambil foto / pilih dari galeri'}
                    </span>
                    <span className="text-xs text-muted-foreground">
                        JPG, PNG, atau WEBP · maks. 5 MB
                    </span>
                </label>
            )}
            <input
                id="bukti"
                type="file"
                accept="image/jpeg,image/png,image/webp"
                className="sr-only"
                onChange={pilih}
            />
        </FormField>
    );
}
