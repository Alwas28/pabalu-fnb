<h3>Menambah karyawan</h3>
<ol>
    <li>Buka <a href="{{ route('employees.index') }}">Karyawan</a>, klik <b>Tambah</b>.</li>
    <li>Isi nama dan <b>email</b> karyawan.</li>
    <li>Pilih <b>role</b> dan <b>outlet</b> tempatnya bekerja (Owner dan Business Admin otomatis mengakses semua outlet).</li>
    <li>Karyawan masuk dengan <b>Akun Pabalu</b> memakai email tersebut. Belum punya? Minta karyawan mendaftar di pabalu.id dengan email yang sama.</li>
</ol>
<p>Jumlah pengguna aktif dibatasi oleh paket. Karyawan yang berhenti cukup <b>dinonaktifkan</b>; riwayat transaksinya tetap tersimpan.</p>

<h3>Role bawaan</h3>
<ul>
    <li><b>Owner</b>: semua akses, termasuk persetujuan void/refund, keuangan, dan langganan.</li>
    <li><b>Business Admin</b>: menu, resep, meja, pembelian, pelanggan, karyawan, pengaturan.</li>
    <li><b>Manager Outlet</b>: kasir, diskon, shift, menu, stok, pembelian, pengeluaran, laporan outletnya.</li>
    <li><b>Supervisor</b>: kasir, diskon, shift, dan pesanan.</li>
    <li><b>Kasir</b>: kasir, pesanan, dan shift.</li>
    <li><b>Kitchen Staff</b>: antrean dapur.</li>
    <li><b>Inventory Staff</b>: stok dan pembelian.</li>
</ul>

<h3>Hak akses role</h3>
<p>Owner bisa menyesuaikan izin tiap role di <b>Pengaturan → Hak Akses Role</b> (paket yang memiliki fitur ini).</p>
