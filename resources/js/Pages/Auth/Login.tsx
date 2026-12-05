import { Head, useForm } from '@inertiajs/react';
import PasswordInput from '@/Components/password-input';
import { Button } from '@/Components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardFooter,
    CardHeader,
    CardTitle,
} from '@/Components/ui/card';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import AuthLayout from '@/Layouts/auth-layout';
import { endpoint } from '@/lib/endpoint';
import { cn } from '@/lib/utils';

/**
 * Akun lokal diperiksa di SiBoard; akun lain (siswa, guru, karyawan) diperiksa ke Master Data.
 * Setelah berhasil, server mengarahkan ke halaman yang tadi diminta (atau dasbor).
 */
export default function Login() {
    const form = useForm({ login: '', password: '', ingat: false });

    const kirim = (e: React.FormEvent) => {
        e.preventDefault();
        form.submit(endpoint.auth.login(), {
            onFinish: () => form.reset('password'),
        });
    };

    const galat = 'border-destructive focus-visible:ring-destructive';

    return (
        <AuthLayout>
            <Head title="Masuk" />

            <Card className="shadow-xs">
                <CardHeader className="space-y-1">
                    <CardTitle className="text-xl font-semibold tracking-tight">
                        Masuk ke Akun
                    </CardTitle>
                    <CardDescription>
                        Gunakan akun Master Data yayasan: email, NISN (siswa),
                        atau NIP/NUPTK (guru & karyawan)
                    </CardDescription>
                </CardHeader>

                <form onSubmit={kirim}>
                    <CardContent className="space-y-4">
                        <div className="space-y-2">
                            <Label htmlFor="login">Email / NISN / NIP</Label>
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
                                className={cn(form.errors.login && galat)}
                            />
                            {form.errors.login && (
                                <p className="text-xs font-medium text-destructive">
                                    {form.errors.login}
                                </p>
                            )}
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="password">Kata Sandi</Label>
                            <PasswordInput
                                id="password"
                                required
                                autoComplete="current-password"
                                placeholder="••••••••"
                                value={form.data.password}
                                onChange={(e) =>
                                    form.setData('password', e.target.value)
                                }
                                className={cn(form.errors.password && galat)}
                            />
                            {form.errors.password && (
                                <p className="text-xs font-medium text-destructive">
                                    {form.errors.password}
                                </p>
                            )}
                        </div>

                        <div className="flex items-center space-x-2 pt-1">
                            <Checkbox
                                id="ingat"
                                checked={form.data.ingat}
                                onCheckedChange={(v) =>
                                    form.setData('ingat', v === true)
                                }
                            />
                            <Label
                                htmlFor="ingat"
                                className="cursor-pointer text-xs font-normal text-muted-foreground"
                            >
                                Ingat saya di perangkat ini
                            </Label>
                        </div>
                    </CardContent>

                    <CardFooter className="flex flex-col space-y-3 pt-6">
                        <Button
                            type="submit"
                            className="w-full cursor-pointer"
                            disabled={form.processing}
                        >
                            {form.processing
                                ? 'Memproses...'
                                : 'Masuk Sekarang'}
                        </Button>

                        <p className="text-center text-xs text-muted-foreground">
                            Lupa kata sandi? Akun dikelola Master Data yayasan,
                            hubungi admin yayasan.
                        </p>
                    </CardFooter>
                </form>
            </Card>
        </AuthLayout>
    );
}
