<?php

namespace App\Enums;

/**
 * Izin (permission) aplikasi F&B.
 *
 * Nilai enum dipakai langsung sebagai nama ability Gate, sehingga bisa dipakai
 * di Blade (@can('menu.manage')), policy, maupun middleware route ('can:menu.manage').
 */
enum Permission: string
{
    // Penjualan & operasional
    case UsePos = 'pos.use';
    case ViewOrders = 'orders.view';
    case ApproveTransactions = 'transactions.approve';
    case ViewKitchen = 'kitchen.view';
    case ManageTables = 'tables.manage';
    case ManageShifts = 'shifts.manage';

    // Menu
    case ManageMenu = 'menu.manage';
    case ManageRecipes = 'recipes.manage';

    // Persediaan
    case ManageInventory = 'inventory.manage';
    case ManagePurchasing = 'purchasing.manage';

    // Bisnis
    case ManageCustomers = 'customers.manage';
    case ManageEmployees = 'employees.manage';
    case ViewFinance = 'finance.view';
    case RecordExpenses = 'expenses.record';
    case ViewReports = 'reports.view';
    case ManageSettings = 'settings.manage';
    case ManagePaymentGateway = 'payment-gateway.manage';

    // Hak khusus owner
    case ApproveRefunds = 'refunds.approve';
    case ManageRoles = 'roles.manage';
    case ManageSubscription = 'subscription.manage';

    public function label(): string
    {
        return match ($this) {
            self::UsePos => 'Menggunakan kasir (POS)',
            self::ViewOrders => 'Melihat pesanan & transaksi',
            self::ApproveTransactions => 'Memberi diskon, membatalkan pesanan & menghapus item',
            self::ViewKitchen => 'Melihat & memperbarui antrean dapur',
            self::ManageTables => 'Mengelola meja & area',
            self::ManageShifts => 'Membuka & menutup shift kasir',
            self::ManageMenu => 'Mengelola menu & kategori',
            self::ManageRecipes => 'Mengelola resep & bahan baku',
            self::ManageInventory => 'Mengelola stok bahan',
            self::ManagePurchasing => 'Mengelola pembelian & supplier',
            self::ManageCustomers => 'Mengelola pelanggan',
            self::ManageEmployees => 'Mengelola karyawan & pengguna',
            self::ViewFinance => 'Melihat keuangan',
            self::RecordExpenses => 'Mencatat pengeluaran outlet',
            self::ViewReports => 'Melihat laporan',
            self::ManageSettings => 'Mengelola bisnis & outlet',
            self::ManagePaymentGateway => 'Mengatur payment gateway',
            self::ApproveRefunds => 'Menyetujui void & refund pesanan lunas',
            self::ManageRoles => 'Mengatur hak akses role',
            self::ManageSubscription => 'Mengelola paket langganan',
        };
    }

    /** Kelompok untuk tampilan matriks hak akses. */
    public function group(): string
    {
        return match ($this) {
            self::UsePos, self::ViewOrders, self::ApproveTransactions, self::ViewKitchen, self::ManageTables, self::ManageShifts => 'Penjualan & operasional',
            self::ManageMenu, self::ManageRecipes => 'Menu & resep',
            self::ManageInventory, self::ManagePurchasing => 'Persediaan & pembelian',
            self::ManageCustomers, self::ManageEmployees, self::ViewFinance, self::RecordExpenses, self::ViewReports => 'Bisnis',
            self::ManageSettings, self::ManagePaymentGateway, self::ApproveRefunds, self::ManageRoles, self::ManageSubscription => 'Pengaturan & khusus owner',
        };
    }

    /**
     * Fitur paket yang wajib dimiliki bisnis agar permission ini berlaku (null = fitur inti).
     * Dipakai Gate, sehingga route 'can:…', menu sidebar, dan @can ikut terkunci sesuai paket.
     */
    public function requiredFeature(): ?Feature
    {
        return match ($this) {
            self::ManageTables => Feature::Tables,
            self::ViewKitchen => Feature::KitchenDisplay,
            // Halaman Resep & Bahan juga tempat mengelola bahan baku; bagian resepnya dikunci Feature::Recipes.
            self::ManageRecipes => Feature::Inventory,
            self::ManageInventory => Feature::Inventory,
            self::ManagePurchasing => Feature::Purchasing,
            self::ManageCustomers => Feature::Customers,
            self::ViewFinance => Feature::Finance,
            self::RecordExpenses => Feature::Expenses,
            self::ViewReports => Feature::Reports,
            self::ManagePaymentGateway => Feature::PaymentGateway,
            self::ManageRoles => Feature::RolePermissions,
            default => null,
        };
    }
}
