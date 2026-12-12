<p>Halaman <a href="{{ route('pos') }}">Kasir (POS)</a> dipakai untuk mencatat penjualan. Kasir hanya bisa bertransaksi setelah <a href="{{ route('help', 'shift') }}">shift dibuka</a>.</p>

<h3>Membuat pesanan</h3>
<ol>
    <li>Pilih jenis layanan: <b>Dine-in</b>, <b>Takeaway</b>, atau <b>Delivery</b> (sesuai yang diaktifkan di outlet).</li>
    <li>Klik menu untuk menambahkannya. Menu dengan varian/topping akan menampilkan pilihan dulu.</li>
    <li>Ubah jumlah dengan tombol + / −, atau klik baris untuk mengubah pilihan dan catatan.</li>
    <li>Untuk dine-in dengan manajemen meja aktif, pilih nomor meja.</li>
    <li>Opsional: pilih atau tambah <b>pelanggan</b> (paket yang memiliki fitur pelanggan).</li>
</ol>

<h3>Diskon</h3>
<p>Diskon (persen atau nominal) hanya bisa diberikan oleh Owner, Manager Outlet, dan Supervisor. Kasir biasa perlu meminta bantuan mereka. Isi alasan diskon agar tercatat di laporan.</p>

<h3>Pembayaran & split payment</h3>
<ol>
    <li>Klik <b>Bayar</b>, pilih metode (tunai, QRIS, kartu, transfer, e-wallet sesuai pengaturan outlet).</li>
    <li>Untuk tunai, isi uang diterima; kembalian dihitung otomatis.</li>
    <li>Pelanggan membayar dengan beberapa cara? Tambahkan baris pembayaran lain (<b>split payment</b>) sampai total terpenuhi.</li>
    <li>Selesaikan transaksi, lalu cetak struk. Struk memuat QR yang bisa dipindai pelanggan untuk membuka struk digital.</li>
</ol>

<h3>Bayar nanti (open bill)</h3>
<p>Bila outlet mengaktifkan <i>Dine-in boleh bayar nanti</i>, pesanan dine-in bisa disimpan dulu, ditambah item kapan saja, lalu dibayar di akhir. Pesanan terbuka tampil di daftar pesanan aktif kasir.</p>
<ul>
    <li><b>Hapus item</b> dari pesanan terbuka disertai alasan (tercatat sebagai void item).</li>
    <li><b>Gabung pesanan</b>: satukan dua open bill, mis. dua meja yang bayar bersama.</li>
    <li><b>Pindah meja</b> dan <b>batalkan pesanan</b> yang belum dibayar juga tersedia.</li>
</ul>

<h3>Riwayat pesanan</h3>
<p>Semua transaksi tersimpan di <a href="{{ route('orders.index') }}">Pesanan</a>. Buka detailnya untuk mencetak ulang struk atau mengajukan void/refund (lihat <a href="{{ route('help', 'void-refund') }}">Void, refund & persetujuan</a>).</p>

<div class="help-tip"><b>Printer:</b> di web, struk dicetak lewat dialog cetak browser. Untuk printer thermal Bluetooth, gunakan <a href="{{ route('help', 'aplikasi-android') }}">aplikasi kasir Android</a>.</div>
