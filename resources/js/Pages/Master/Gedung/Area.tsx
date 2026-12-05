import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import {
    ArrowLeft,
    Crosshair,
    Eraser,
    ExternalLink,
    Save,
    Trash2,
    Undo2,
} from 'lucide-react';
import { useState } from 'react';
import {
    MapContainer,
    Marker,
    Polygon,
    TileLayer,
    Tooltip,
    useMapEvents,
} from 'react-leaflet';
import InputError from '@/Components/input-error';
import PageHeader from '@/Components/page-header';
import { Button } from '@/Components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/Components/ui/card';
import { Spinner } from '@/Components/ui/spinner';
import { ToggleGroup, ToggleGroupItem } from '@/Components/ui/toggle-group';
import { cn } from '@/lib/utils';
import { Head, Link } from '@inertiajs/react';
import { useForm } from '@/hooks/use-form';
import { endpoint } from '@/lib/endpoint';
import { TILE } from '@/lib/peta';
import { rute } from '@/lib/rute';
import type { Daftar } from '@/types';

/** Titik poligon: [lat, lng] (urutan Leaflet), sama dengan format kolom gedung.poligon. */
type Titik = [number, number];

type GedungArea = {
    id: number;
    kode: string;
    nama: string;
    poligon: Titik[];
    sumber: 'master' | 'lokal';
    /** true = area mengikuti bangunan di Master Data: hanya ditampilkan, diubah di Master Data. */
    area_dari_master: boolean;
    /** Editor area bangunan di Master Data (hanya gedung dari Master Data). */
    master_area_url: string | null;
};

type Props = {
    gedung: GedungArea;
    gedungLain: GedungArea[];
    peta: { lat: number; lng: number; zoom: number };
};

/** Titik tengah peta bila gedung belum punya poligon (diatur lewat .env saat build). */
type TitikTengah = { lat: number; lng: number; zoom: number };

// 7 angka desimal ≈ 1 cm, cukup untuk batas lahan.
const bulatkan = (n: number) => Math.round(n * 1e7) / 1e7;

function ikonTitik(terpilih: boolean, nomor: number) {
    return L.divIcon({
        className: '',
        iconSize: [22, 22],
        iconAnchor: [11, 11],
        html: `<div class="flex size-[22px] items-center justify-center rounded-full border-2 border-white text-[10px] font-semibold text-white shadow ${
            terpilih ? 'bg-amber-500' : 'bg-blue-600'
        }">${nomor}</div>`,
    });
}

function KlikPeta({ onKlik }: { onKlik: (t: Titik) => void }) {
    useMapEvents({
        click: (e) => onKlik([bulatkan(e.latlng.lat), bulatkan(e.latlng.lng)]),
    });

    return null;
}

function EditorArea({ gedung, gedungLain, peta }: Props) {
    // Area dari Master Data hanya ditampilkan; titik tidak bisa ditambah, digeser, atau dihapus.
    const bacaSaja = gedung.area_dari_master;
    const form = useForm<{ poligon: Titik[] }>({ poligon: gedung.poligon });
    const [riwayat, setRiwayat] = useState<Titik[][]>([]);
    const [terpilih, setTerpilih] = useState<number | null>(null);
    const [lapisan, setLapisan] = useState<keyof typeof TILE>('satelit');
    const [gps, setGps] = useState<{ memuat: boolean; pesan: string | null }>({
        memuat: false,
        pesan: null,
    });

    const titik = form.data.poligon;

    const ubah = (baru: Titik[]) => {
        setRiwayat((r) => [...r, titik]);
        form.setData('poligon', baru);
    };

    /** Titik baru disisipkan setelah titik terpilih, atau di akhir bila tidak ada yang dipilih. */
    const tambah = (t: Titik) => {
        const posisi = terpilih === null ? titik.length : terpilih + 1;
        ubah([...titik.slice(0, posisi), t, ...titik.slice(posisi)]);
        setTerpilih(posisi);
    };

    const geser = (indeks: number, t: Titik) =>
        ubah(titik.map((lama, i) => (i === indeks ? t : lama)));

    const hapus = (indeks: number) => {
        ubah(titik.filter((_, i) => i !== indeks));
        setTerpilih(null);
    };

    const urungkan = () => {
        const sebelumnya = riwayat.at(-1);
        if (sebelumnya === undefined) {
            return;
        }
        setRiwayat((r) => r.slice(0, -1));
        form.setData('poligon', sebelumnya);
        setTerpilih(null);
    };

    const dariGps = () => {
        if (!('geolocation' in navigator)) {
            setGps({ memuat: false, pesan: 'Browser tidak mendukung GPS.' });
            return;
        }
        setGps({ memuat: true, pesan: null });
        navigator.geolocation.getCurrentPosition(
            (pos) => {
                tambah([
                    bulatkan(pos.coords.latitude),
                    bulatkan(pos.coords.longitude),
                ]);
                setGps({
                    memuat: false,
                    pesan: `Titik ditambahkan dari GPS (akurasi ±${Math.round(pos.coords.accuracy)} m).`,
                });
            },
            (err) =>
                setGps({
                    memuat: false,
                    pesan:
                        err.code === err.PERMISSION_DENIED
                            ? 'Izin lokasi ditolak browser.'
                            : 'Gagal mengambil lokasi GPS. Coba di area terbuka.',
                }),
            { enableHighAccuracy: true, timeout: 20_000, maximumAge: 0 },
        );
    };

    const simpan = () =>
        form.submit(endpoint.gedung.area(gedung.id), {
            onSuccess: () => setRiwayat([]),
        });

    const batasAwal =
        gedung.poligon.length >= 3 ? L.latLngBounds(gedung.poligon) : undefined;

    return (
        <>
            <Head title={`Area ${gedung.nama}`} />
            <div className="flex flex-1 flex-col gap-6">
                <PageHeader
                    title={`Area ${gedung.nama}`}
                    description={
                        bacaSaja
                            ? 'Area ini mengikuti bangunan di Master Data dan dipakai untuk geofencing presensi.'
                            : 'Klik peta untuk menambah titik mengelilingi lahan. Seret titik untuk menggeser, klik titik untuk memilihnya.'
                    }
                    actions={
                        <Button asChild variant="outline">
                            <Link href={rute.gedung}>
                                <ArrowLeft /> Kembali
                            </Link>
                        </Button>
                    }
                />

                <div className="grid gap-4 lg:grid-cols-[1fr_320px]">
                    <div className="relative h-[65vh] min-h-96 overflow-hidden rounded-lg border">
                        <MapContainer
                            bounds={batasAwal}
                            boundsOptions={{ padding: [40, 40] }}
                            center={
                                batasAwal ? undefined : [peta.lat, peta.lng]
                            }
                            zoom={batasAwal ? undefined : peta.zoom}
                            maxZoom={21}
                            className="size-full"
                        >
                            <TileLayer
                                key={lapisan}
                                url={TILE[lapisan].url}
                                attribution={TILE[lapisan].attribution}
                                maxNativeZoom={19}
                                maxZoom={21}
                            />
                            {!bacaSaja && <KlikPeta onKlik={tambah} />}

                            {gedungLain.map((g) => (
                                <Polygon
                                    key={g.id}
                                    positions={g.poligon}
                                    pathOptions={{
                                        color: '#94a3b8',
                                        weight: 1,
                                        fillOpacity: 0.1,
                                        dashArray: '4',
                                    }}
                                >
                                    <Tooltip sticky>{g.nama}</Tooltip>
                                </Polygon>
                            ))}

                            {titik.length >= 2 && (
                                <Polygon
                                    positions={titik}
                                    pathOptions={{
                                        color: '#2563eb',
                                        weight: 2,
                                        fillOpacity:
                                            titik.length >= 3 ? 0.2 : 0,
                                    }}
                                />
                            )}

                            {titik.map((t, i) => (
                                <Marker
                                    key={`${i}-${t[0]}-${t[1]}`}
                                    position={t}
                                    draggable={!bacaSaja}
                                    icon={ikonTitik(i === terpilih, i + 1)}
                                    eventHandlers={
                                        bacaSaja
                                            ? undefined
                                            : {
                                                  click: () =>
                                                      setTerpilih(
                                                          i === terpilih
                                                              ? null
                                                              : i,
                                                      ),
                                                  dragend: (e) => {
                                                      const ll = (
                                                          e.target as L.Marker
                                                      ).getLatLng();
                                                      geser(i, [
                                                          bulatkan(ll.lat),
                                                          bulatkan(ll.lng),
                                                      ]);
                                                  },
                                              }
                                    }
                                />
                            ))}
                        </MapContainer>

                        <div className="absolute top-3 right-3 z-[1000]">
                            <ToggleGroup
                                type="single"
                                value={lapisan}
                                onValueChange={(v) =>
                                    v && setLapisan(v as keyof typeof TILE)
                                }
                                className="rounded-md bg-background shadow"
                            >
                                <ToggleGroupItem
                                    value="satelit"
                                    className="px-3 text-xs"
                                >
                                    Satelit
                                </ToggleGroupItem>
                                <ToggleGroupItem
                                    value="peta"
                                    className="px-3 text-xs"
                                >
                                    Peta
                                </ToggleGroupItem>
                            </ToggleGroup>
                        </div>
                    </div>

                    {bacaSaja ? (
                        <KartuAreaMaster gedung={gedung} />
                    ) : (
                        <Card>
                            <CardHeader>
                                <CardTitle className="text-base">
                                    {titik.length} titik
                                </CardTitle>
                                <CardDescription>
                                    {titik.length < 3
                                        ? 'Minimal 3 titik agar area bisa disimpan.'
                                        : terpilih !== null
                                          ? `Titik ${terpilih + 1} dipilih: klik peta untuk menyisipkan titik setelahnya.`
                                          : 'Titik baru ditambahkan di akhir.'}
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <div className="grid grid-cols-2 gap-2">
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        onClick={dariGps}
                                        disabled={gps.memuat}
                                    >
                                        {gps.memuat ? (
                                            <Spinner />
                                        ) : (
                                            <Crosshair />
                                        )}{' '}
                                        Titik dari GPS
                                    </Button>
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        onClick={urungkan}
                                        disabled={riwayat.length === 0}
                                    >
                                        <Undo2 /> Urungkan
                                    </Button>
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        onClick={() =>
                                            terpilih !== null && hapus(terpilih)
                                        }
                                        disabled={terpilih === null}
                                    >
                                        <Trash2 /> Hapus titik
                                    </Button>
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        onClick={() => {
                                            ubah([]);
                                            setTerpilih(null);
                                        }}
                                        disabled={titik.length === 0}
                                    >
                                        <Eraser /> Kosongkan
                                    </Button>
                                </div>
                                {gps.pesan && (
                                    <p className="text-xs text-muted-foreground">
                                        {gps.pesan}
                                    </p>
                                )}

                                <ol className="max-h-64 space-y-1 overflow-y-auto text-xs">
                                    {titik.map((t, i) => (
                                        <li key={`${i}-${t[0]}-${t[1]}`}>
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    setTerpilih(
                                                        i === terpilih
                                                            ? null
                                                            : i,
                                                    )
                                                }
                                                className={cn(
                                                    'flex w-full justify-between rounded px-2 py-1 font-mono hover:bg-accent',
                                                    i === terpilih &&
                                                        'bg-amber-100 dark:bg-amber-950',
                                                )}
                                            >
                                                <span>{i + 1}.</span>
                                                <span>
                                                    {t[0].toFixed(7)},{' '}
                                                    {t[1].toFixed(7)}
                                                </span>
                                            </button>
                                        </li>
                                    ))}
                                </ol>

                                <InputError message={form.errors.poligon} />

                                <Button
                                    className="w-full"
                                    onClick={simpan}
                                    disabled={
                                        form.processing ||
                                        (titik.length > 0 && titik.length < 3)
                                    }
                                >
                                    {form.processing ? <Spinner /> : <Save />}
                                    {titik.length === 0
                                        ? 'Simpan (hapus area)'
                                        : 'Simpan area'}
                                </Button>
                                <p className="text-xs text-muted-foreground">
                                    Tips: untuk akurasi terbaik, berjalanlah ke
                                    tiap sudut lahan dan gunakan “Titik dari
                                    GPS”, lalu rapikan di peta satelit.
                                </p>
                                {gedung.master_area_url && (
                                    <p className="rounded-md border border-dashed p-2 text-xs text-muted-foreground">
                                        Bangunan ini berasal dari Master Data
                                        tetapi areanya belum digambar di sana.
                                        Area yang digambar di Master Data (menu
                                        Bangunan → Area) dipakai bersama
                                        aplikasi lain dan menggantikan area
                                        SiBoard ini saat sinkronisasi.{' '}
                                        <a
                                            href={gedung.master_area_url}
                                            target="_blank"
                                            rel="noreferrer"
                                            className="font-medium underline underline-offset-2"
                                        >
                                            Buka di Master Data
                                        </a>
                                    </p>
                                )}
                            </CardContent>
                        </Card>
                    )}
                </div>
            </div>
        </>
    );
}

/** Panel samping untuk area yang dikelola Master Data: daftar titik saja, tanpa tombol ubah. */
function KartuAreaMaster({ gedung }: { gedung: GedungArea }) {
    return (
        <Card>
            <CardHeader>
                <CardTitle className="text-base">
                    {gedung.poligon.length} titik · Master Data
                </CardTitle>
                <CardDescription>
                    Area gedung ini mengikuti batas bangunan di Master Data dan
                    diperbarui setiap sinkronisasi. Untuk mengubahnya, buka
                    editor area di Master Data lalu jalankan sinkronisasi.
                </CardDescription>
            </CardHeader>
            <CardContent className="space-y-4">
                {gedung.master_area_url && (
                    <Button asChild className="w-full">
                        <a
                            href={gedung.master_area_url}
                            target="_blank"
                            rel="noreferrer"
                        >
                            <ExternalLink /> Ubah di Master Data
                        </a>
                    </Button>
                )}
                <ol className="max-h-64 space-y-1 overflow-y-auto text-xs">
                    {gedung.poligon.map((t, i) => (
                        <li
                            key={`${i}-${t[0]}-${t[1]}`}
                            className="flex justify-between px-2 py-1 font-mono"
                        >
                            <span>{i + 1}.</span>
                            <span>
                                {t[0].toFixed(7)}, {t[1].toFixed(7)}
                            </span>
                        </li>
                    ))}
                </ol>
            </CardContent>
        </Card>
    );
}

export default function AreaGedung({
    gedung,
    semua,
    peta,
}: {
    gedung: GedungArea;
    semua: Daftar<GedungArea>;
    // Titik tengah peta bila gedung belum punya poligon (config asrama.peta).
    peta: TitikTengah;
}) {
    const data = gedung;
    // Gedung lain ditampilkan samar sebagai acuan agar poligon tidak saling tumpang tindih.
    const gedungLain = semua.data.filter(
        (g) => g.id !== data.id && g.poligon.length >= 3,
    );

    return (
        <EditorArea
            key={data.id}
            gedung={data}
            gedungLain={gedungLain}
            peta={peta}
        />
    );
}
