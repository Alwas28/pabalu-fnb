<p>Resep menghubungkan menu dengan bahan baku, sehingga Anda tahu <b>food cost</b> (modal bahan) tiap porsi dan stok bahan bisa berkurang otomatis.</p>

<h3>1. Daftarkan bahan baku</h3>
<ol>
    <li>Buka <a href="{{ route('recipes.index') }}">Resep & Bahan</a>, tab bahan.</li>
    <li>Tambah bahan: nama, satuan dasar (gram, ml, pcs, dll.), satuan beli beserta isinya (mis. 1 karung = 25.000 g), dan stok minimum.</li>
    <li>Harga bahan dihitung otomatis dari rata-rata harga beli (pembelian & belanja cepat) di tiap outlet.</li>
</ol>

<h3>2. Susun resep</h3>
<ol>
    <li>Pilih menu, lalu klik atur resep.</li>
    <li>Tambahkan bahan beserta takarannya per porsi. Varian dan modifier bisa punya takaran sendiri (mis. Large memakai susu lebih banyak).</li>
    <li>Simpan. Food cost per porsi dan persentasenya terhadap harga jual langsung terlihat.</li>
</ol>

<h3>3. Potong stok otomatis (opsional)</h3>
<p>Aktifkan <i>Kurangi stok bahan otomatis dari resep</i> di <a href="{{ route('help', 'pengaturan-outlet') }}">pengaturan outlet</a>. Setiap penjualan akan mengurangi stok bahan sesuai resep; void yang disetujui mengembalikannya. Bila nonaktif, resep tetap dipakai untuk menghitung food cost.</p>

<div class="help-tip"><b>Tips:</b> food cost ideal F&B umumnya 25–35% dari harga jual. Menu di atas itu layak dicek ulang harga atau takarannya.</div>
