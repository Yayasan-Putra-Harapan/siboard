import { Button } from '@/Components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/Components/ui/dialog';

/** Lihat foto bukti izin. Mengganti foto dilakukan lewat tombol "Ubah". */
export default function DialogBukti({
    nama,
    url,
}: {
    nama: string;
    url: string | null;
}) {
    if (!url) {
        return (
            <span className="text-xs text-muted-foreground">Tanpa bukti</span>
        );
    }

    return (
        <Dialog>
            <DialogTrigger asChild>
                <Button variant="link" size="sm" className="h-auto p-0 text-xs">
                    Lihat bukti
                </Button>
            </DialogTrigger>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle>Bukti izin {nama}</DialogTitle>
                    <DialogDescription>
                        Hanya siswa yang bersangkutan dan petugas asrama yang
                        bisa melihat foto ini.
                    </DialogDescription>
                </DialogHeader>
                <a href={url} target="_blank" rel="noreferrer">
                    <img
                        src={url}
                        alt={`Bukti izin ${nama}`}
                        className="max-h-[60vh] w-full rounded-md border object-contain"
                    />
                </a>
            </DialogContent>
        </Dialog>
    );
}
