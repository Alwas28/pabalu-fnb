<h3>Mode dapur</h3>
<p>Atur di <a href="{{ route('help', 'pengaturan-outlet') }}">pengaturan outlet</a>:</p>
<ul>
    <li><b>Tiket cetak</b>: setiap pesanan mencetak tiket dapur. Cocok untuk dapur kecil.</li>
    <li><b>Layar dapur</b>: pesanan tampil di <a href="{{ route('kitchen.index') }}">Antrean Dapur</a> pada tablet/monitor dapur (paket dengan kitchen display).</li>
</ul>

<h3>Memakai Antrean Dapur</h3>
<ol>
    <li>Pesanan baru muncul berstatus <b>Antre</b>, urut dari yang paling lama.</li>
    <li>Klik item atau pesanan untuk memajukan tahap: <i>Dimasak</i> → <i>Siap</i> → <i>Disajikan</i>. Tahap Dimasak dan Siap bisa dimatikan di pengaturan outlet bila tidak perlu.</li>
    <li>Pesanan yang semua itemnya disajikan hilang dari antrean.</li>
</ol>

<h3>Meja & area</h3>
<ol>
    <li>Aktifkan <i>Gunakan manajemen meja</i> di pengaturan outlet.</li>
    <li>Buka <a href="{{ route('tables.index') }}">Meja & Area</a>, tambah meja satu per satu atau sekaligus (mis. M1–M20), dan kelompokkan per area (Indoor, Outdoor, Lantai 2).</li>
    <li>Opsional: aktifkan <i>Lacak status meja</i>. Meja otomatis terisi saat ada pesanan dine-in dan kosong saat pesanan dilunasi; bisa juga dikosongkan manual.</li>
</ol>
