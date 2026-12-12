<p>Stok bahan dicatat <b>per outlet</b>. Semua perubahan tersimpan sebagai riwayat, sehingga Anda bisa melacak dari mana selisih berasal.</p>

<h3>Memantau stok</h3>
<p>Buka <a href="{{ route('inventory.index') }}">Stok Bahan</a>. Bahan di bawah stok minimum ditandai agar segera dibeli. Klik bahan untuk melihat riwayat pergerakannya.</p>

<h3>Stok bertambah & berkurang dari mana?</h3>
<ul>
    <li><b>Masuk</b>: penerimaan pembelian (PO), belanja cepat, transfer masuk, pengembalian dari void.</li>
    <li><b>Keluar</b>: pemakaian resep saat penjualan, waste/rusak, retur ke supplier, transfer keluar.</li>
    <li><b>Penyesuaian</b>: koreksi manual dan hasil stok opname.</li>
</ul>

<h3>Waste & penyesuaian</h3>
<p>Di baris bahan, pilih aksi untuk mencatat bahan rusak/terbuang (<b>waste</b>) atau koreksi jumlah. Selalu isi alasannya.</p>

<h3>Transfer antar-outlet</h3>
<p>Klik <b>Transfer</b>, pilih outlet tujuan dan bahan yang dikirim. Stok outlet asal berkurang dan outlet tujuan bertambah. Fitur ini tersedia di paket yang mencakup transfer stok.</p>

<h3>Stok opname</h3>
<ol>
    <li>Buka <a href="{{ route('inventory.counts.index') }}">Stok Opname</a>, mulai opname baru.</li>
    <li>Hitung fisik tiap bahan dan isi jumlahnya.</li>
    <li>Selesaikan opname. Selisih antara catatan dan fisik otomatis dibukukan dan masuk laporan <i>Waste & Selisih Opname</i>.</li>
</ol>

<p>Posisi stok bisa diunduh sebagai Excel dari halaman Stok Bahan (paket dengan ekspor Excel).</p>
