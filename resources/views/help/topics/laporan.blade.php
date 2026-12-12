<h3>Dashboard</h3>
<p><a href="{{ route('dashboard') }}">Dashboard</a> menampilkan ringkasan hari ini: penjualan, jumlah transaksi, menu terlaris, dan stok menipis.</p>

<h3>Laporan</h3>
<p>Buka <a href="{{ route('reports.index') }}">Laporan</a>, pilih jenis laporan, outlet, dan rentang tanggal. Jenis yang tersedia:</p>
<ul>
    <li>Penjualan per hari, per outlet, per kasir, per layanan</li>
    <li>Menu terlaris, per kategori, dan menu tidak laku</li>
    <li>Pembayaran (per metode)</li>
    <li>Diskon, refund & void</li>
    <li>Persediaan, waste & selisih opname, pembelian per supplier</li>
    <li>Laba per outlet</li>
</ul>
<p>Klik <b>Ekspor CSV</b> untuk mengunduh laporan yang sedang tampil (bisa dibuka di Excel/Google Sheets).</p>

<h3>Keuangan</h3>
<p><a href="{{ route('finance.index') }}">Keuangan</a> merangkum omzet, food cost, pengeluaran, dan laba per periode. Paket dengan ekspor Excel bisa mengunduh laporan keuangan lengkap.</p>

<h3>Pengeluaran</h3>
<p>Catat biaya operasional (gaji, listrik, sewa, gas, dll.) di <a href="{{ route('expenses.index') }}">Pengeluaran</a> dengan kategori dan outlet. Pengeluaran masuk ke perhitungan laba.</p>

<div class="help-tip"><b>Tips:</b> laba hanya akurat bila resep (food cost) dan pengeluaran dicatat lengkap.</div>
