<?php

namespace App\Notifications;

use App\Support\Auth\SsoAccounts;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Undangan karyawan saat SSO Akun Pabalu diwajibkan: karyawan masuk dengan Akun Pabalu
 * memakai email yang didaftarkan owner (akun otomatis tertaut lewat email yang sama).
 */
class StaffInvitation extends Notification
{
    public function __construct(public string $businessName, public string $roleLabel, public string $invitedBy) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $register = SsoAccounts::registerUrl().'?'.http_build_query(['email' => $notifiable->email]);

        return (new MailMessage)
            ->subject("Undangan bergabung di {$this->businessName} — Pabalu F&B")
            ->greeting('Halo, '.$notifiable->name.'!')
            ->line("{$this->invitedBy} menambahkan kamu sebagai **{$this->roleLabel}** di **{$this->businessName}** pada Pabalu F&B.")
            ->line('Pabalu memakai satu akun untuk semua aplikasinya. Buat Akun Pabalu dengan email ini (atau masuk bila sudah punya), lalu verifikasi emailnya.')
            ->action('Buat / Masuk Akun Pabalu', $register)
            ->line('Setelah itu buka '.route('login').' dan klik "Masuk dengan Akun Pabalu".')
            ->line('Bila kamu tidak mengenal bisnis ini, abaikan email ini.');
    }
}
