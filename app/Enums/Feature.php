<?php

namespace App\Enums;

/**
 * Fitur yang bisa dibuka/dikunci oleh paket langganan.
 *
 * Fitur inti (kasir, pesanan, menu dasar, shift, cetak struk, karyawan sesuai kuota) selalu tersedia
 * dan tidak tercantum di sini. Fitur yang berpasangan dengan Permission dikunci lewat Gate
 * (lihat Permission::requiredFeature()), sehingga menu, route, dan tombol ikut terkunci otomatis.
 */
enum Feature: string
{
    case MenuVariants = 'menu_variants';
    case Inventory = 'inventory';
    case Purchasing = 'purchasing';
    case Recipes = 'recipes';
    case StockTransfer = 'stock_transfer';
    case Tables = 'tables';
    case KitchenDisplay = 'kitchen_display';
    case Customers = 'customers';
    case Expenses = 'expenses';
    case Reports = 'reports';
    case Finance = 'finance';
    case ExcelExport = 'excel_export';
    case RolePermissions = 'role_permissions';
    case AuditLog = 'audit_log';
    case OfflinePos = 'offline_pos';
    case PaymentGateway = 'payment_gateway';

    public function label(): string
    {
        return match ($this) {
            self::MenuVariants => 'Varian & modifier menu',
            self::Inventory => 'Manajemen stok bahan & stock opname',
            self::Purchasing => 'Pembelian, supplier & belanja cepat',
            self::Recipes => 'Resep & potong stok otomatis',
            self::StockTransfer => 'Transfer stok antar-outlet',
            self::Tables => 'Manajemen meja & area',
            self::KitchenDisplay => 'Layar dapur (kitchen display)',
            self::Customers => 'Manajemen pelanggan',
            self::Expenses => 'Pencatatan pengeluaran',
            self::Reports => 'Laporan penjualan lengkap',
            self::Finance => 'Laporan keuangan & laba',
            self::ExcelExport => 'Ekspor laporan Excel',
            self::RolePermissions => 'Pengaturan hak akses role',
            self::AuditLog => 'Riwayat perubahan (audit log)',
            self::OfflinePos => 'Kasir offline (aplikasi Android)',
            self::PaymentGateway => 'Payment gateway',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::MenuVariants => 'fa-layer-group',
            self::Inventory => 'fa-warehouse',
            self::Purchasing => 'fa-truck',
            self::Recipes => 'fa-book-open',
            self::StockTransfer => 'fa-right-left',
            self::Tables => 'fa-chair',
            self::KitchenDisplay => 'fa-tv',
            self::Customers => 'fa-users',
            self::Expenses => 'fa-money-bill-wave',
            self::Reports => 'fa-chart-line',
            self::Finance => 'fa-wallet',
            self::ExcelExport => 'fa-file-excel',
            self::RolePermissions => 'fa-user-shield',
            self::AuditLog => 'fa-clock-rotate-left',
            self::OfflinePos => 'fa-cloud-arrow-up',
            self::PaymentGateway => 'fa-credit-card',
        };
    }

    /** Kelompok untuk tampilan matriks fitur di panel super admin. */
    public function group(): string
    {
        return match ($this) {
            self::MenuVariants, self::Tables, self::KitchenDisplay, self::OfflinePos, self::Customers => 'Penjualan & menu',
            self::Inventory, self::Purchasing, self::Recipes, self::StockTransfer => 'Persediaan',
            self::Expenses, self::Reports, self::Finance, self::ExcelExport => 'Keuangan & laporan',
            self::RolePermissions, self::AuditLog, self::PaymentGateway => 'Pengaturan lanjutan',
        };
    }

    /**
     * @param  array<int, mixed>|null  $values
     * @return list<self>
     */
    public static function fromValues(?array $values): array
    {
        return array_values(array_filter(array_map(fn ($value) => is_string($value) ? self::tryFrom($value) : null, $values ?? [])));
    }
}
