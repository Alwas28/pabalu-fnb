<p>Menu yang Anda buat di sini tampil di kasir web dan aplikasi Android.</p>

<h3>Kategori</h3>
<p>Buka <a href="{{ route('menu.categories') }}">Menu → Kategori</a> untuk membuat kelompok menu. Urutan kategori menentukan urutan tab di kasir.</p>

<h3>Menambah menu</h3>
<ol>
    <li>Buka <a href="{{ route('menu.items.index') }}">Daftar Menu</a>, klik <b>Tambah Menu</b>.</li>
    <li>Isi nama, kategori, dan harga dasar.</li>
    <li>Unggah <b>foto</b>: setelah memilih gambar, geser & perbesar untuk memotongnya menjadi persegi.</li>
    <li><b>Harga per outlet</b>: isi harga khusus bila berbeda di outlet tertentu, atau matikan menu di outlet yang tidak menjualnya.</li>
    <li>Simpan. Menu langsung muncul di kasir.</li>
</ol>

<h3>Varian (ukuran)</h3>
<p>Tambahkan varian seperti Regular / Large dengan harga masing-masing. Kasir akan diminta memilih varian saat menambahkan menu.</p>

<h3>Modifier & topping</h3>
<p>Di <a href="{{ route('menu.modifiers') }}">Modifier & Topping</a>, buat grup pilihan (mis. Level Pedas, Topping) beserta harga tambahannya, lalu pasangkan ke menu di form menu. Grup bisa wajib dipilih atau opsional.</p>

<div class="help-tip"><b>Stok habis?</b> Nonaktifkan menu sementara agar tidak bisa dipesan, tanpa menghapusnya.</div>
