import { Head, useForm, usePage } from '@inertiajs/react';
import {
    ArrowRight,
    CalendarCheck2,
    CircleAlert,
    DoorOpen,
    Loader2,
    LogIn,
    MapPinCheckInside,
    ShieldCheck,
} from 'lucide-react';
import PasswordInput from '@/Components/password-input';
import { Alert, AlertDescription } from '@/Components/ui/alert';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import AuthLayout from '@/Layouts/auth-layout';
import { endpoint } from '@/lib/endpoint';
import { ke } from '@/lib/rute';
import { cn } from '@/lib/utils';

interface Props {
    /** Portal SSO yayasan sudah dikonfigurasi (config/sso.php). */
    sso: boolean;
}

/**
 * Dua cara masuk:
 *  - "Masuk dengan Akun Yayasan" (SSO): halaman penuh ke portal SSO, kembali ke /auth/callback.
 *    Kegagalannya dikirim server sebagai `errors.sso`.
 *  - Form kata sandi: akun lokal diperiksa di SIBoard; akun lain (siswa, guru, karyawan) ke Master Data.
 * "Ingat saya" berlaku untuk keduanya. Setelah berhasil, server mengarahkan ke halaman yang tadi
 * diminta (atau dasbor).
 */
export default function Login({ sso }: Props) {
    const form = useForm({ login: '', password: '', ingat: false });
    const galatSso = usePage().props.errors?.sso;

    const kirim = (e: React.FormEvent) => {
        e.preventDefault();
        form.submit(endpoint.auth.login(), {
            onFinish: () => form.reset('password'),
        });
    };

    const alamatSso = ke('sso.masuk') + (form.data.ingat ? '?ingat=1' : '');
    const galat = 'border-destructive focus-visible:ring-destructive';
    const tombolUtama =
        'h-11 w-full cursor-pointer rounded-xl bg-[#14274E] text-sm font-semibold text-white shadow-md shadow-[#14274E]/15 transition-all hover:-translate-y-0.5 hover:bg-[#25539E] dark:bg-[#25539E] dark:shadow-none dark:hover:bg-[#2E62B4]';
    const tombolKedua =
        'h-11 w-full cursor-pointer rounded-xl border-[#DCE7F7] bg-white text-sm font-semibold text-[#14274E] transition-all hover:-translate-y-0.5 hover:bg-[#EEF4FC] dark:border-white/15 dark:bg-[#101F3A] dark:text-sky-100 dark:hover:bg-[#173468]';

    return (
        <AuthLayout>
            <Head title="Masuk" />

            <div className="grid overflow-hidden rounded-[2rem] border border-[#DCE7F7] bg-white shadow-xl shadow-[#14274E]/8 lg:grid-cols-12 dark:border-white/10 dark:bg-[#0F1B33] dark:shadow-none">
                {/* Panel Kiri: Visual Boarding & Identitas */}
                <div className="relative hidden flex-col justify-between overflow-hidden p-9 text-white lg:col-span-5 lg:flex">
                    <img
                        src="/asset/boarding.jpeg"
                        alt=""
                        aria-hidden="true"
                        className="pointer-events-none absolute inset-0 h-full w-full scale-105 object-cover object-center blur-[2px]"
                    />
                    <div
                        aria-hidden="true"
                        className="pointer-events-none absolute inset-0 bg-gradient-to-br from-[#0F2143]/95 via-[#173468]/88 to-[#25539E]/82"
                    />
                    <div
                        aria-hidden="true"
                        className="pointer-events-none absolute -right-16 -bottom-16 h-56 w-56 rounded-full bg-[#F4C453]/15 blur-2xl"
                    />

                    <div className="relative">
                        <div className="flex items-center gap-3">
                            <img
                                src="/asset/logoyayasan.png"
                                alt="Logo Yayasan Putra Harapan"
                                className="h-10 w-10 rounded-xl bg-white/95 object-contain p-1 shadow-sm"
                            />
                            <div>
                                <div className="flex items-center gap-2">
                                    <span className="text-lg font-bold tracking-tight">
                                        SIBoard
                                    </span>
                                    <span className="rounded-full bg-white/15 px-2.5 py-0.5 text-[10px] font-semibold tracking-wider text-[#F4C453] uppercase">
                                        Boarding
                                    </span>
                                </div>
                                <p className="text-xs text-sky-200">
                                    Yayasan Putra Harapan
                                </p>
                            </div>
                        </div>

                        <h1 className="mt-10 text-2xl leading-snug font-bold tracking-tight">
                            Satu Portal untuk Seluruh Aktivitas{' '}
                            <span className="text-[#F4C453] italic">
                                Boarding
                            </span>
                        </h1>

                        <p className="mt-3 text-sm leading-relaxed text-sky-100/85">
                            Akses layanan presensi lokasi, pengajuan izin,
                            jadwal kegiatan, serta pemantauan asrama secara
                            terpadu dan aman.
                        </p>
                    </div>

                    <div className="relative mt-10 space-y-3">
                        <div className="flex items-center gap-3 rounded-2xl border border-white/12 bg-white/8 px-3.5 py-2.5 backdrop-blur-xs">
                            <MapPinCheckInside className="size-4 shrink-0 text-[#F4C453]" />
                            <span className="text-xs font-medium text-sky-50">
                                Presensi terjadwal berbasis geofence
                            </span>
                        </div>
                        <div className="flex items-center gap-3 rounded-2xl border border-white/12 bg-white/8 px-3.5 py-2.5 backdrop-blur-xs">
                            <DoorOpen className="size-4 shrink-0 text-[#F4C453]" />
                            <span className="text-xs font-medium text-sky-50">
                                Pengajuan izin keluar & dispensasi digital
                            </span>
                        </div>
                        <div className="flex items-center gap-3 rounded-2xl border border-white/12 bg-white/8 px-3.5 py-2.5 backdrop-blur-xs">
                            <CalendarCheck2 className="size-4 shrink-0 text-[#F4C453]" />
                            <span className="text-xs font-medium text-sky-50">
                                Informasi jadwal kegiatan & hunian asrama
                            </span>
                        </div>
                    </div>
                </div>

                {/* Panel Kanan: Formulir Login */}
                <div className="flex flex-col justify-center p-6 sm:p-10 lg:col-span-7 lg:p-12">
                    <div className="mx-auto w-full max-w-md">
                        <div className="inline-flex items-center gap-1.5 rounded-full bg-[#EEF4FC] px-3 py-1 text-[11px] font-semibold text-[#25539E] dark:bg-[#173468] dark:text-sky-200">
                            <ShieldCheck className="size-3.5" />
                            Autentikasi Terintegrasi
                        </div>

                        <h2 className="mt-4 text-2xl font-bold tracking-tight text-[#0F2143] sm:text-3xl dark:text-white">
                            Masuk ke Akun
                        </h2>
                        <p className="mt-2 text-sm leading-relaxed text-slate-600 dark:text-slate-300">
                            {sso
                                ? 'Gunakan akun yayasan, satu akun untuk semua aplikasi Putra Harapan.'
                                : 'Gunakan akun Master Data yayasan: email, NISN (siswa), atau NIP/NUPTK (guru & karyawan).'}
                        </p>

                        <form onSubmit={kirim} className="mt-7 space-y-5">
                            {galatSso && (
                                <Alert
                                    variant="destructive"
                                    className="rounded-xl"
                                >
                                    <CircleAlert />
                                    <AlertDescription className="text-destructive">
                                        {galatSso}
                                    </AlertDescription>
                                </Alert>
                            )}

                            {sso && (
                                <>
                                    {/* Bukan <Link>: portal SSO di domain lain, harus pindah halaman penuh. */}
                                    <Button asChild className={tombolUtama}>
                                        <a href={alamatSso}>
                                            <LogIn className="size-4" />
                                            <span>
                                                Masuk dengan Akun Yayasan
                                            </span>
                                        </a>
                                    </Button>

                                    <div className="flex items-center gap-3 text-xs text-slate-500 dark:text-slate-400">
                                        <span className="h-px flex-1 bg-[#DCE7F7] dark:bg-white/10" />
                                        atau dengan kata sandi
                                        <span className="h-px flex-1 bg-[#DCE7F7] dark:bg-white/10" />
                                    </div>
                                </>
                            )}

                            <div className="space-y-2">
                                <Label
                                    htmlFor="login"
                                    className="text-xs font-semibold tracking-wide text-[#0F2143] uppercase dark:text-slate-200"
                                >
                                    Email / NISN / NIP
                                </Label>
                                <Input
                                    id="login"
                                    type="text"
                                    required
                                    autoComplete="username"
                                    autoCapitalize="none"
                                    spellCheck={false}
                                    placeholder="nama@putraharapan.sch.id atau 0091234501"
                                    value={form.data.login}
                                    onChange={(e) =>
                                        form.setData('login', e.target.value)
                                    }
                                    className={cn(
                                        'h-11 rounded-xl border-[#DCE7F7] bg-[#F8FAFE] px-3.5 text-sm focus-visible:border-[#25539E] focus-visible:ring-[#25539E]/20 dark:border-white/15 dark:bg-[#101F3A]',
                                        form.errors.login && galat,
                                    )}
                                />
                                {form.errors.login && (
                                    <p className="text-xs font-medium text-destructive">
                                        {form.errors.login}
                                    </p>
                                )}
                            </div>

                            <div className="space-y-2">
                                <Label
                                    htmlFor="password"
                                    className="text-xs font-semibold tracking-wide text-[#0F2143] uppercase dark:text-slate-200"
                                >
                                    Kata Sandi
                                </Label>
                                <PasswordInput
                                    id="password"
                                    required
                                    autoComplete="current-password"
                                    placeholder="••••••••"
                                    value={form.data.password}
                                    onChange={(e) =>
                                        form.setData('password', e.target.value)
                                    }
                                    className={cn(
                                        'h-11 rounded-xl border-[#DCE7F7] bg-[#F8FAFE] px-3.5 text-sm focus-visible:border-[#25539E] focus-visible:ring-[#25539E]/20 dark:border-white/15 dark:bg-[#101F3A]',
                                        form.errors.password && galat,
                                    )}
                                />
                                {form.errors.password && (
                                    <p className="text-xs font-medium text-destructive">
                                        {form.errors.password}
                                    </p>
                                )}
                            </div>

                            <div className="flex items-center space-x-2.5 pt-0.5">
                                <Checkbox
                                    id="ingat"
                                    checked={form.data.ingat}
                                    onCheckedChange={(v) =>
                                        form.setData('ingat', v === true)
                                    }
                                />
                                <Label
                                    htmlFor="ingat"
                                    className="cursor-pointer text-xs font-normal text-slate-600 dark:text-slate-300"
                                >
                                    Ingat saya di perangkat ini
                                </Label>
                            </div>

                            <Button
                                type="submit"
                                variant={sso ? 'outline' : 'default'}
                                disabled={form.processing}
                                className={sso ? tombolKedua : tombolUtama}
                            >
                                {form.processing ? (
                                    <>
                                        <Loader2 className="size-4 animate-spin" />
                                        <span>Memproses...</span>
                                    </>
                                ) : (
                                    <>
                                        <span>
                                            {sso
                                                ? 'Masuk dengan Kata Sandi'
                                                : 'Masuk Sekarang'}
                                        </span>
                                        <ArrowRight className="size-4" />
                                    </>
                                )}
                            </Button>

                            <p className="border-t border-[#EEF4FC] pt-4 text-center text-xs leading-relaxed text-slate-500 dark:border-white/10 dark:text-slate-400">
                                Lupa kata sandi? Akun dikelola Master Data
                                yayasan, hubungi admin yayasan.
                            </p>
                        </form>
                    </div>
                </div>
            </div>
        </AuthLayout>
    );
}
