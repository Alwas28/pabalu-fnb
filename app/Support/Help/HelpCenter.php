<?php

namespace App\Support\Help;

use App\Enums\Feature;
use App\Enums\Permission;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Panduan penggunaan aplikasi (menu "Panduan" & konteks chatbot bantuan).
 *
 * Isi tiap topik ada di resources/views/help/topics/{slug}.blade.php. Topik tampil bila role pengguna
 * memiliki salah satu 'permissions' (null = semua pengguna). Topik yang fiturnya di luar paket tetap
 * tampil, ditandai paket yang membukanya. 'routes' menghubungkan halaman aplikasi dengan topiknya
 * (tombol "?" di header).
 */
class HelpCenter
{
    /**
     * @return array<string, array{title: string, icon: string, summary: string, keywords: string, permissions: ?list<Permission>, feature: ?Feature, routes: list<string>}>
     */
    public static function all(): array
    {
        return [
            'mulai-cepat' => [
                'title' => 'Mulai cepat',
                'icon' => 'fa-rocket',
                'summary' => 'Langkah pertama menyiapkan usaha: outlet, menu, pajak, karyawan, sampai transaksi pertama.',
                'keywords' => 'awal pertama setup siapkan daftar onboarding baru mulai',
                'permissions' => [Permission::ManageSettings],
                'feature' => null,
                'routes' => ['dashboard', 'onboarding'],
            ],
            'kasir' => [
                'title' => 'Kasir & transaksi',
                'icon' => 'fa-cash-register',
                'summary' => 'Membuat pesanan di kasir, diskon, pelanggan, bayar nanti, split payment, dan cetak struk.',
                'keywords' => 'pos jual transaksi pesanan order bayar pembayaran split diskon struk cetak qris tunai kembalian bayar nanti open bill gabung',
                'permissions' => [Permission::UsePos, Permission::ViewOrders],
                'feature' => null,
                'routes' => ['pos', 'orders.*'],
            ],
            'shift' => [
                'title' => 'Shift kasir',
                'icon' => 'fa-clock',
                'summary' => 'Buka shift dengan modal awal, catat kas masuk/keluar, lalu tutup shift dan cetak rekap.',
                'keywords' => 'shift buka tutup modal kas laci setoran selisih rekap cetak',
                'permissions' => [Permission::ManageShifts, Permission::UsePos],
                'feature' => null,
                'routes' => ['shifts.*'],
            ],
            'void-refund' => [
                'title' => 'Void, refund & persetujuan',
                'icon' => 'fa-stamp',
                'summary' => 'Membatalkan atau mengembalikan transaksi yang sudah dibayar, dengan persetujuan owner.',
                'keywords' => 'void refund batal kembali uang retur persetujuan approve tolak salah input',
                'permissions' => [Permission::ApproveRefunds, Permission::ViewOrders],
                'feature' => null,
                'routes' => ['approvals.index'],
            ],
            'menu' => [
                'title' => 'Menu, kategori & varian',
                'icon' => 'fa-utensils',
                'summary' => 'Menambah menu, foto, harga per outlet, kategori, varian ukuran, dan modifier/topping.',
                'keywords' => 'menu produk item harga kategori varian ukuran modifier topping foto outlet tersedia habis',
                'permissions' => [Permission::ManageMenu],
                'feature' => null,
                'routes' => ['menu.*'],
            ],
            'resep' => [
                'title' => 'Resep & bahan baku',
                'icon' => 'fa-book-open',
                'summary' => 'Mencatat bahan baku, resep per menu, food cost, dan potong stok otomatis.',
                'keywords' => 'resep bahan baku food cost hpp modal porsi potong stok otomatis takaran',
                'permissions' => [Permission::ManageRecipes],
                'feature' => Feature::Recipes,
                'routes' => ['recipes.index'],
            ],
            'stok' => [
                'title' => 'Stok bahan & stok opname',
                'icon' => 'fa-warehouse',
                'summary' => 'Memantau stok per outlet, mencatat waste & penyesuaian, transfer antar-outlet, dan stok opname.',
                'keywords' => 'stok persediaan inventory bahan minimum habis waste rusak penyesuaian transfer opname hitung selisih',
                'permissions' => [Permission::ManageInventory],
                'feature' => Feature::Inventory,
                'routes' => ['inventory.*'],
            ],
            'pembelian' => [
                'title' => 'Pembelian & supplier',
                'icon' => 'fa-truck',
                'summary' => 'Purchase order ke supplier, menerima barang, mencatat pembayaran, retur, dan belanja cepat.',
                'keywords' => 'pembelian beli supplier po purchase order terima barang bayar hutang retur belanja cepat pasar',
                'permissions' => [Permission::ManagePurchasing],
                'feature' => Feature::Purchasing,
                'routes' => ['purchasing.*'],
            ],
            'dapur-meja' => [
                'title' => 'Dapur & meja',
                'icon' => 'fa-fire-burner',
                'summary' => 'Antrean dapur (layar atau tiket cetak), tahap masak, serta pengaturan meja dan area.',
                'keywords' => 'dapur kitchen antrean tiket masak siap disajikan meja area denah dine in nomor meja',
                'permissions' => [Permission::ViewKitchen, Permission::ManageTables, Permission::ManageSettings],
                'feature' => null,
                'routes' => ['kitchen.index', 'tables.index'],
            ],
            'laporan' => [
                'title' => 'Laporan & keuangan',
                'icon' => 'fa-chart-line',
                'summary' => 'Laporan penjualan, menu terlaris, laba, pengeluaran, dan ekspor CSV/Excel.',
                'keywords' => 'laporan penjualan omzet laba rugi keuangan pengeluaran biaya ekspor csv excel download terlaris kasir',
                'permissions' => [Permission::ViewReports, Permission::ViewFinance, Permission::RecordExpenses],
                'feature' => null,
                'routes' => ['reports.index', 'finance.index', 'expenses.index'],
            ],
            'pelanggan' => [
                'title' => 'Pelanggan',
                'icon' => 'fa-users',
                'summary' => 'Menyimpan data pelanggan dan melihat riwayat belanjanya.',
                'keywords' => 'pelanggan customer member nomor hp riwayat belanja',
                'permissions' => [Permission::ManageCustomers],
                'feature' => Feature::Customers,
                'routes' => ['customers.index'],
            ],
            'karyawan' => [
                'title' => 'Karyawan & hak akses',
                'icon' => 'fa-user-group',
                'summary' => 'Menambah karyawan, memilih role, menugaskan outlet, dan mengatur hak akses role.',
                'keywords' => 'karyawan pegawai staf user tambah undang role peran hak akses izin outlet nonaktif kasir manager',
                'permissions' => [Permission::ManageEmployees],
                'feature' => null,
                'routes' => ['employees.index', 'settings.roles'],
            ],
            'pengaturan-outlet' => [
                'title' => 'Pengaturan bisnis & outlet',
                'icon' => 'fa-shop',
                'summary' => 'Layanan, pajak, service charge, metode pembayaran, struk, dan kasir offline per outlet.',
                'keywords' => 'pengaturan outlet cabang pajak pb1 ppn service charge metode pembayaran struk kertas footer jam buka layanan takeaway delivery offline perangkat',
                'permissions' => [Permission::ManageSettings],
                'feature' => null,
                'routes' => ['settings.business', 'settings.outlets.*', 'settings.audit'],
            ],
            'langganan' => [
                'title' => 'Paket langganan',
                'icon' => 'fa-crown',
                'summary' => 'Isi tiap paket, cara upgrade, pembayaran, dan apa yang terjadi saat paket berakhir.',
                'keywords' => 'paket langganan upgrade free starter business professional enterprise bayar harga kuota terkunci masa tenggang',
                'permissions' => [Permission::ManageSubscription],
                'feature' => null,
                'routes' => ['subscription'],
            ],
            'akun-pabalu' => [
                'title' => 'Akun Pabalu & masuk',
                'icon' => 'fa-circle-user',
                'summary' => 'Masuk dengan Akun Pabalu, lupa kata sandi, ganti outlet, dan profil.',
                'keywords' => 'login masuk akun pabalu sso password kata sandi lupa daftar profil keluar logout',
                'permissions' => null,
                'feature' => null,
                'routes' => ['profile'],
            ],
            'aplikasi-android' => [
                'title' => 'Aplikasi kasir Android',
                'icon' => 'fa-mobile-screen',
                'summary' => 'Memasang aplikasi kasir di HP/tablet, printer Bluetooth, dan mode offline.',
                'keywords' => 'android aplikasi apk hp tablet printer bluetooth thermal offline sinkron perangkat',
                'permissions' => [Permission::UsePos, Permission::ManageSettings],
                'feature' => null,
                'routes' => [],
            ],
        ];
    }

    /**
     * Topik yang boleh dilihat pengguna, ditambah 'slug' & 'locked' (fitur di luar paket bisnisnya).
     *
     * @return array<string, array<string, mixed>>
     */
    public static function for(User $user): array
    {
        $business = $user->activeBusiness();
        $topics = [];

        foreach (self::all() as $slug => $topic) {
            if ($topic['permissions'] !== null && ! collect($topic['permissions'])->contains(fn (Permission $p) => $user->roleAllows($p))) {
                continue;
            }

            $locked = $topic['feature'] !== null && $business !== null && ! $business->hasFeature($topic['feature']);
            $topics[$slug] = $topic + ['slug' => $slug, 'locked' => $locked];
        }

        return $topics;
    }

    /** Topik untuk halaman (nama route) yang sedang dibuka, bila pengguna boleh melihatnya. */
    public static function topicForRoute(User $user, ?string $routeName): ?string
    {
        if ($routeName === null) {
            return null;
        }

        foreach (self::for($user) as $slug => $topic) {
            foreach ($topic['routes'] as $pattern) {
                if (Str::is($pattern, $routeName)) {
                    return $slug;
                }
            }
        }

        return null;
    }

    /**
     * Isi topik sebagai teks biasa (untuk pencarian & konteks chatbot).
     *
     * @param  bool  $withLinks  tulis tautan sebagai "teks (/path)" agar chatbot bisa menautkan halaman
     */
    public static function plainText(string $slug, bool $withLinks = false): string
    {
        $html = view('help.topics.'.$slug)->render();

        if ($withLinks) {
            $html = preg_replace_callback('/<a\s[^>]*href="([^"]+)"[^>]*>(.*?)<\/a>/is', function (array $m): string {
                $path = parse_url(html_entity_decode($m[1]), PHP_URL_PATH) ?: '/';

                return $m[2].' ('.$path.')';
            }, $html);
        }

        $text = strip_tags(preg_replace('/<(\/?)(p|li|h3|h4|div|tr|br)\b[^>]*>/i', "\n", $html));

        return trim(preg_replace("/\n\s*\n+/", "\n", html_entity_decode($text, ENT_QUOTES)));
    }

    /**
     * Cari topik: judul & kata kunci berbobot lebih tinggi daripada isi.
     *
     * @return list<array<string, mixed>>
     */
    public static function search(User $user, string $query, int $limit = 5): array
    {
        $words = collect(preg_split('/\s+/', Str::lower(trim($query))))->filter(fn (string $w) => mb_strlen($w) >= 3)->values();

        if ($words->isEmpty()) {
            return [];
        }

        $results = [];

        foreach (self::for($user) as $slug => $topic) {
            $head = Str::lower($topic['title'].' '.$topic['summary'].' '.$topic['keywords']);
            $body = Str::lower(self::plainText($slug));
            $score = $words->sum(fn (string $w) => (str_contains($head, $w) ? 3 : 0) + min(substr_count($body, $w), 3));

            if ($score > 0) {
                $results[] = $topic + ['score' => $score];
            }
        }

        usort($results, fn (array $a, array $b) => $b['score'] <=> $a['score']);

        return array_slice($results, 0, $limit);
    }

    /** Nama paket termurah yang membuka fitur ini, untuk label "Tersedia di paket …". */
    public static function planNameFor(Feature $feature, User $user): ?string
    {
        $business = $user->activeBusiness();

        if ($business === null) {
            return null;
        }

        return Plan::query()->forType($business->type())->where('is_active', true)->get()
            ->first(fn (Plan $plan) => $plan->includes($feature))?->name;
    }
}
