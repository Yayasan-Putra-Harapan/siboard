import { Link } from '@inertiajs/react';
import { ArrowLeft, Moon, Sun } from 'lucide-react';
import type { ReactNode } from 'react';
import { MerekAplikasi } from '@/Components/navigasi-aplikasi';
import { useAppearance } from '@/hooks/use-appearance';

/** Layout halaman tamu (login) selaras dengan palet warna SIBoard & SIPus. */
export default function AuthLayout({ children }: { children: ReactNode }) {
    const { resolvedAppearance, updateAppearance } = useAppearance();

    const toggleTema = () => {
        updateAppearance(resolvedAppearance === 'dark' ? 'light' : 'dark');
    };

    return (
        <div className="relative flex min-h-screen flex-col justify-between overflow-hidden bg-gradient-to-br from-[#F4F8FD] via-[#FAFBFD] to-[#EEF4FC] text-[#0F2143] antialiased dark:from-[#08101F] dark:via-[#091224] dark:to-[#0B162C] dark:text-slate-100">
            {/* Aksen latar dekoratif */}
            <div
                aria-hidden="true"
                className="pointer-events-none absolute -top-32 -right-32 h-96 w-96 rounded-full bg-[#25539E]/10 blur-3xl dark:bg-sky-400/10"
            />
            <div
                aria-hidden="true"
                className="pointer-events-none absolute -bottom-32 -left-32 h-96 w-96 rounded-full bg-[#F4C453]/15 blur-3xl dark:bg-[#F4C453]/5"
            />

            {/* Top Bar */}
            <header className="relative z-10 mx-auto flex w-full max-w-6xl items-center justify-between px-4 pt-5 sm:px-6 lg:px-8">
                <Link
                    href="/"
                    className="inline-flex items-center gap-2 rounded-full border border-[#DCE7F7] bg-white/85 px-3.5 py-2 text-xs font-semibold text-[#14274E] shadow-xs backdrop-blur-md transition-colors hover:bg-[#EEF4FC] dark:border-white/15 dark:bg-[#101F3A]/80 dark:text-sky-100 dark:hover:bg-[#173468]"
                >
                    <ArrowLeft className="size-3.5" />
                    <span>Kembali ke Beranda</span>
                </Link>

                <button
                    type="button"
                    onClick={toggleTema}
                    aria-label={
                        resolvedAppearance === 'dark'
                            ? 'Aktifkan mode terang'
                            : 'Aktifkan mode gelap'
                    }
                    className="inline-flex h-9 w-9 cursor-pointer items-center justify-center rounded-full border border-[#DCE7F7] bg-white/85 text-[#14274E] shadow-xs backdrop-blur-md transition-colors hover:bg-[#EEF4FC] dark:border-white/15 dark:bg-[#101F3A]/80 dark:text-sky-200 dark:hover:bg-[#173468]"
                >
                    {resolvedAppearance === 'dark' ? (
                        <Sun className="size-4" />
                    ) : (
                        <Moon className="size-4" />
                    )}
                </button>
            </header>

            {/* Konten utama */}
            <main className="relative z-10 mx-auto flex w-full max-w-5xl flex-1 flex-col items-center justify-center px-4 py-8 sm:px-6 lg:px-8">
                <div className="mb-6 lg:hidden">
                    <Link href="/">
                        <MerekAplikasi />
                    </Link>
                </div>

                <div className="w-full">{children}</div>
            </main>

            <footer className="relative z-10 pb-5 text-center text-xs text-slate-500 dark:text-slate-400">
                Yayasan Putra Harapan • Portal SIBoard
            </footer>
        </div>
    );
}
