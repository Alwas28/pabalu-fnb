<?php

namespace App\Enums;

/**
 * Jenis bisnis. Setiap jenis punya katalog fitur dan daftar paket langganannya sendiri.
 * Saat ini aplikasi ini hanya melayani F&B; jenis lain (mis. laundry) ditambahkan di sini.
 */
enum BusinessType: string
{
    case Fnb = 'fnb';

    public function label(): string
    {
        return match ($this) {
            self::Fnb => 'F&B (Kafe & Restoran)',
        };
    }

    /**
     * Fitur yang bisa diatur per paket untuk jenis bisnis ini.
     *
     * @return list<Feature>
     */
    public function features(): array
    {
        return match ($this) {
            self::Fnb => Feature::cases(),
        };
    }
}
