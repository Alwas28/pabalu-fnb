<p>Catat pembelian bahan agar stok bertambah otomatis dan pengeluaran ke supplier terlacak.</p>

<h3>Supplier</h3>
<p>Daftarkan pemasok di <a href="{{ route('purchasing.suppliers') }}">Pembelian → Supplier</a>: nama, kontak, dan alamat.</p>

<h3>Purchase order (PO)</h3>
<ol>
    <li>Di <a href="{{ route('purchasing.index') }}">Pembelian</a>, buat PO baru: pilih outlet, supplier, bahan, jumlah, dan harga.</li>
    <li>Simpan sebagai <b>Draft</b>, lalu klik <b>Pesan</b> saat dikirim ke supplier.</li>
    <li>Saat barang datang, klik <b>Terima</b> dan isi jumlah yang benar-benar diterima. Bisa diterima sebagian; status menjadi <i>Diterima sebagian</i> sampai lengkap.</li>
    <li>Catat <b>pembayaran</b> ke supplier (bisa dicicil). Sisa tagihan terlihat di daftar PO.</li>
    <li>Barang rusak/tidak sesuai? Gunakan <b>Retur</b>; stok berkurang kembali.</li>
</ol>

<h3>Belanja cepat</h3>
<p>Untuk belanja harian tanpa PO (mis. ke pasar), pakai <a href="{{ route('purchasing.quick') }}">Belanja Cepat</a>: isi bahan, jumlah, dan total harga. Stok langsung bertambah dan tercatat sebagai pengeluaran.</p>

<div class="help-tip"><b>Tips:</b> setiap penerimaan barang memperbarui harga rata-rata bahan di outlet tersebut, sehingga food cost di resep selalu mendekati kondisi nyata.</div>
