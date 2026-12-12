<p>Ikuti urutan ini agar outlet siap berjualan di hari pertama.</p>

<h3>1. Siapkan usaha & outlet</h3>
<ol>
    <li>Masuk dengan <b>Akun Pabalu</b>. Outlet F&B yang Anda buat di pabalu.id otomatis muncul di aplikasi ini saat masuk.</li>
    <li>Belum punya outlet? Buka <a href="{{ route('settings.business') }}">Pengaturan → Bisnis & Outlet</a>, lalu klik <b>Tambah Outlet</b> (Anda diarahkan ke pabalu.id untuk mengisi data outlet).</li>
    <li>Jumlah outlet mengikuti paket langganan. Lihat topik <a href="{{ route('help', 'langganan') }}">Paket langganan</a>.</li>
</ol>

<h3>2. Atur outlet</h3>
<p>Buka outlet di <a href="{{ route('settings.business') }}">Bisnis & Outlet</a> lalu atur: jenis layanan (dine-in, takeaway, delivery), meja, dapur, pajak & service charge, metode pembayaran, dan struk. Detailnya di <a href="{{ route('help', 'pengaturan-outlet') }}">Pengaturan bisnis & outlet</a>.</p>

<h3>3. Isi menu</h3>
<ol>
    <li>Buat kategori di <a href="{{ route('menu.categories') }}">Menu → Kategori</a> (mis. Makanan, Minuman, Snack).</li>
    <li>Tambah menu di <a href="{{ route('menu.items.index') }}">Daftar Menu</a>: nama, kategori, harga, dan foto.</li>
    <li>Bila harga di tiap outlet berbeda, isi harga khusus per outlet di form menu.</li>
</ol>

<h3>4. Tambah karyawan</h3>
<p>Di <a href="{{ route('employees.index') }}">Karyawan</a>, tambahkan email karyawan, pilih role (mis. Kasir), dan outlet tempatnya bekerja. Karyawan masuk memakai Akun Pabalu dengan email tersebut.</p>

<h3>5. Transaksi pertama</h3>
<ol>
    <li>Buka <a href="{{ route('shifts.index') }}">Shift Kasir</a> dan mulai shift dengan modal awal di laci.</li>
    <li>Buka <a href="{{ route('pos') }}">Kasir (POS)</a>, pilih menu, lalu klik <b>Bayar</b>.</li>
    <li>Cetak struk atau tunjukkan QR struk digital ke pelanggan.</li>
    <li>Di akhir hari, tutup shift dan cek <a href="{{ route('dashboard') }}">Dashboard</a> atau <a href="{{ route('reports.index') }}">Laporan</a>.</li>
</ol>

<div class="help-tip"><b>Tips:</b> mulai dengan sedikit menu terlaris dulu, lalu lengkapi sambil berjalan. Stok bahan & resep bisa diaktifkan belakangan.</div>
