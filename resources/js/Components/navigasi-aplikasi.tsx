import { Link, usePage } from '@inertiajs/react';
import {
    Activity,
    BedDouble,
    Building2,
    CalendarOff,
    ClipboardCheck,
    ClipboardList,
    Clock,
    DoorOpen,
    HeartPulse,
    LayoutDashboard,
    ListChecks,
    MapPinCheckInside,
    Megaphone,
    ShieldAlert,
    UserRound,
    Users,
    UsersRound,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { Badge } from '@/Components/ui/badge';
import { useAkun } from '@/hooks/use-auth';
import { rute } from '@/lib/rute';
import { cn } from '@/lib/utils';

type ItemMenu = { title: string; href: string; icon: LucideIcon };
type GrupMenu = { label: string; items: ItemMenu[] };

/** Menu aktif bila URL sekarang sama dengan, atau berada di bawah, alamat menu. */
function aktif(pathname: string, href: string): boolean {
    return href === '/'
        ? pathname === '/'
        : pathname === href || pathname.startsWith(`${href}/`);
}

/** Grup menu sesuai hak akses (`can` dari server). Grup tanpa item tidak ditampilkan. */
function useGrupMenu(): GrupMenu[] {
    const user = useAkun();
    const { can } = user;

    const grup: GrupMenu[] = [
        {
            label: 'Utama',
            items: [
                { title: 'Dasbor', href: rute.dasbor, icon: LayoutDashboard },
            ],
        },
        {
            label: 'Presensi',
            items: [
                ...(can.presensi
                    ? [
                          {
                              title: 'Presensi Saya',
                              href: rute.presensi,
                              icon: MapPinCheckInside,
                          },
                      ]
                    : []),
                ...(can.petugasAsrama
                    ? [
                          {
                              title: 'Pantau Presensi',
                              href: rute.pantauPresensi,
                              icon: Activity,
                          },
                          {
                              title: 'Rekap Presensi',
                              href: rute.rekapPresensi,
                              icon: ClipboardCheck,
                          },
                      ]
                    : []),
                ...(can.kelolaAsrama
                    ? [
                          {
                              title: 'Sesi Presensi',
                              href: rute.sesiPresensi,
                              icon: Clock,
                          },
                          {
                              title: 'Hari Libur',
                              href: rute.hariLibur,
                              icon: CalendarOff,
                          },
                      ]
                    : []),
            ],
        },
        {
            label: 'Siswa',
            items: can.siswa
                ? [
                      { title: 'Izin Saya', href: rute.izin, icon: DoorOpen },
                      {
                          title: 'Profil Asrama Saya',
                          href: rute.profilSiswa(user.id),
                          icon: UserRound,
                      },
                  ]
                : [],
        },
        {
            label: 'Operasional Asrama',
            items: can.petugasAsrama
                ? [
                      {
                          title: 'Monitoring Siswa',
                          href: rute.siswa,
                          icon: UsersRound,
                      },
                      {
                          title: 'Kamar & Penghuni',
                          href: rute.kamar,
                          icon: BedDouble,
                      },
                      { title: 'Perizinan', href: rute.izin, icon: DoorOpen },
                      {
                          title: 'Pelanggaran',
                          href: rute.pelanggaran,
                          icon: ShieldAlert,
                      },
                      {
                          title: 'Kunjungan',
                          href: rute.kunjungan,
                          icon: ClipboardList,
                      },
                      {
                          title: 'Kesehatan',
                          href: rute.kesehatan,
                          icon: HeartPulse,
                      },
                  ]
                : [],
        },
        {
            label: 'Pengaturan Asrama',
            items: can.kelolaAsrama
                ? [
                      {
                          title: 'Kategori Pelanggaran',
                          href: rute.kategoriPelanggaran,
                          icon: ListChecks,
                      },
                      {
                          title: 'Pengumuman',
                          href: rute.pengumuman,
                          icon: Megaphone,
                      },
                  ]
                : [],
        },
        {
            label: 'Master Data',
            items: [
                ...(can.kelolaPengguna
                    ? [{ title: 'Pengguna', href: rute.pengguna, icon: Users }]
                    : []),
                ...(can.kelolaAsrama
                    ? [
                          {
                              title: 'Gedung & Area',
                              href: rute.gedung,
                              icon: Building2,
                          },
                      ]
                    : []),
            ],
        },
    ];

    return grup.filter((g) => g.items.length > 0);
}

/** Logo + nama aplikasi di kepala sidebar & halaman login (gaya Master Data). */
export function MerekAplikasi() {
    return (
        <div className="flex items-center gap-3">
            <div className="flex h-9 w-9 items-center justify-center rounded-lg bg-primary text-primary-foreground shadow-xs">
                <BedDouble className="h-5 w-5" />
            </div>
            <div className="text-left">
                <div className="text-sm font-semibold tracking-tight text-foreground">
                    SiBoard
                </div>
                <div className="text-xs text-muted-foreground">
                    Asrama Putra Harapan
                </div>
            </div>
        </div>
    );
}

/** Daftar menu bergrup; dipakai sidebar desktop dan laci menu di layar kecil. */
export function NavigasiAplikasi({ onPilih }: { onPilih?: () => void }) {
    const pathname = usePage().url.split('?')[0];
    const grup = useGrupMenu();
    // Menu yang alamatnya paling panjang & cocok yang disorot (mis. /presensi/sesi, bukan /presensi).
    const hrefAktif = grup
        .flatMap((g) => g.items.map((i) => i.href))
        .filter((href) => aktif(pathname, href))
        .sort((a, b) => b.length - a.length)[0];

    return (
        <nav className="flex-1 space-y-4 overflow-y-auto p-4">
            {grup.map((g, i) => (
                <div key={g.label} className={cn('space-y-1', i > 0 && 'pt-1')}>
                    <div className="px-3 py-1 text-[11px] font-semibold tracking-wider text-muted-foreground uppercase">
                        {g.label}
                    </div>
                    {g.items.map((item) => {
                        const Ikon = item.icon;
                        const sekarang = item.href === hrefAktif;

                        return (
                            <Link
                                key={item.title}
                                href={item.href}
                                onClick={onPilih}
                                aria-current={sekarang ? 'page' : undefined}
                                className={cn(
                                    'flex items-center gap-3 rounded-md px-3 py-2 text-sm font-medium transition-colors',
                                    sekarang
                                        ? 'bg-primary text-primary-foreground shadow-xs'
                                        : 'text-muted-foreground hover:bg-accent hover:text-accent-foreground',
                                )}
                            >
                                <Ikon className="h-4 w-4 shrink-0" />
                                <span>{item.title}</span>
                            </Link>
                        );
                    })}
                </div>
            ))}
        </nav>
    );
}

/** Kartu peran di kaki sidebar: peran + kategori presensi + unit/sumber akun. */
export function KartuPeran() {
    const user = useAkun();

    return (
        <div className="rounded-lg bg-muted/50 p-3 text-xs text-muted-foreground">
            <div className="mb-1 flex items-center justify-between gap-2">
                <span className="font-semibold text-foreground">
                    {user.role_label}
                </span>
                <Badge
                    variant={user.can.kelolaPengguna ? 'default' : 'secondary'}
                    className="h-4 py-0 text-[9px]"
                >
                    {user.sumber === 'master' ? 'Master Data' : 'Lokal'}
                </Badge>
            </div>
            <p>
                {user.sumber === 'master'
                    ? 'Akun Master Data'
                    : 'Akun lokal SiBoard'}
                {user.kategori_label && ` · Presensi ${user.kategori_label}`}
            </p>
        </div>
    );
}
