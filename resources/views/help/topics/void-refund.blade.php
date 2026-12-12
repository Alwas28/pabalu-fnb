<p>Transaksi yang sudah dibayar tidak bisa dihapus. Bila ada kesalahan, ajukan <b>void</b> atau <b>refund</b>; keduanya harus disetujui owner agar tercatat rapi dan mencegah kecurangan.</p>

<h3>Bedanya</h3>
<ul>
    <li><b>Void</b>: membatalkan seluruh transaksi; uang dikembalikan sesuai pembayaran asal.</li>
    <li><b>Refund</b>: mengembalikan sebagian atau seluruh nominal; transaksi tetap tercatat.</li>
</ul>

<h3>Mengajukan</h3>
<ol>
    <li>Buka <a href="{{ route('orders.index') }}">Pesanan</a>, lalu pilih transaksinya.</li>
    <li>Klik ajukan void/refund, pilih jenis, isi nominal (untuk refund) dan alasan.</li>
    <li>Pengajuan masuk ke halaman Persetujuan milik owner.</li>
</ol>

<h3>Menyetujui (owner)</h3>
<ol>
    <li>Buka <a href="{{ route('approvals.index') }}">Persetujuan</a>.</li>
    <li>Periksa transaksi, alasan, dan pengaju, lalu klik <b>Setujui</b> atau <b>Tolak</b>.</li>
    <li>Setelah disetujui, laporan penjualan, kas shift, dan stok bahan (bila potong stok resep aktif) ikut disesuaikan.</li>
</ol>

<p>Riwayat void, refund, dan diskon bisa dilihat di <a href="{{ route('reports.index') }}">Laporan → Diskon, Refund & Void</a>.</p>

<div class="help-tip"><b>Catatan:</b> menghapus item dari pesanan yang <i>belum dibayar</i> (open bill) tidak perlu persetujuan, tetapi tetap tercatat beserta alasannya.</div>
