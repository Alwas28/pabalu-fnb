<?php

namespace App\Support\Auth;

use App\Http\Middleware\EnsureAccountIsActive;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Menautkan akun Pabalu (SSO pabalu.id) ke user lokal aplikasi F&B.
 *
 * Urutan pencocokan: sso_id → email yang sama (akun lama otomatis ditautkan) → buat user baru
 * (lalu diarahkan ke onboarding untuk menyiapkan usaha). Email harus sudah terverifikasi di SSO.
 * User lokal tetap menyimpan role, bisnis, outlet & token kasir; SSO hanya mengurus identitas.
 */
class SsoAccounts
{
    public static function enabled(): bool
    {
        return filled(config('services.pabalu_sso.url')) && filled(config('services.pabalu_sso.client_id'));
    }

    /**
     * @param  array<string, mixed>  $profile  data dari endpoint user SSO
     * @param  bool  $allowCreate  false untuk aplikasi kasir: hanya akun yang sudah ada yang boleh masuk
     *
     * @throws ValidationException
     */
    public function resolve(array $profile, bool $allowCreate = true): User
    {
        $ssoId = (string) ($profile['id'] ?? $profile['sub'] ?? '');
        $email = Str::lower(trim((string) ($profile['email'] ?? '')));
        $verified = ($profile['email_verified'] ?? null) === true || filled($profile['email_verified_at'] ?? null);

        if ($ssoId === '' || $email === '') {
            throw ValidationException::withMessages(['sso' => 'Data akun Pabalu tidak lengkap. Silakan coba lagi.']);
        }
        if (! $verified) {
            throw ValidationException::withMessages(['sso' => 'Email akun Pabalu belum terverifikasi. Verifikasi email di pabalu.id terlebih dahulu.']);
        }

        $user = User::where('sso_id', $ssoId)->first() ?? User::where('email', $email)->first();

        if ($user === null && ! $allowCreate) {
            throw ValidationException::withMessages(['sso' => 'Akun Pabalu ini belum terdaftar di bisnis mana pun. Minta owner menambahkan email Anda sebagai karyawan.']);
        }

        if ($user === null) {
            return User::forceCreate([
                'name' => (string) ($profile['name'] ?? '') ?: Str::before($email, '@'),
                'email' => $email,
                // Login lewat SSO; password lokal acak (bisa diatur lewat "Lupa password" bila perlu).
                'password' => Hash::make(Str::random(48)),
                'email_verified_at' => now(),
                'sso_id' => $ssoId,
                'is_super_admin' => ($profile['is_super_admin'] ?? false) === true,
            ]);
        }

        if ($user->isDeactivated()) {
            throw ValidationException::withMessages(['sso' => EnsureAccountIsActive::MESSAGE]);
        }
        if ($user->sso_id !== null && $user->sso_id !== $ssoId) {
            throw ValidationException::withMessages(['sso' => 'Email ini sudah tertaut ke akun Pabalu lain.']);
        }

        $user->forceFill(['sso_id' => $ssoId, 'email_verified_at' => $user->email_verified_at ?? now()]);
        $this->syncProfile($user, $profile, $email);
        $this->syncSuperAdmin($user, $profile);
        $user->save();

        return $user;
    }

    /**
     * Nama & email mengikuti pabalu.id (sumber identitas). Email hanya diganti bila belum dipakai akun lokal lain.
     *
     * @param  array<string, mixed>  $profile
     */
    private function syncProfile(User $user, array $profile, string $email): void
    {
        $name = Str::limit(trim((string) ($profile['name'] ?? '')), 255, '');

        if ($name !== '') {
            $user->name = $name;
        }

        if ($user->email !== $email && ! User::where('email', $email)->whereKeyNot($user->getKey())->exists()) {
            $user->email = $email;
        }
    }

    /**
     * Status super admin diatur di panel admin pabalu.id. Hanya untuk akun yang bukan anggota bisnis
     * (aturan aplikasi ini); profil SSO lama tanpa kunci is_super_admin tidak mengubah apa pun.
     *
     * @param  array<string, mixed>  $profile
     */
    private function syncSuperAdmin(User $user, array $profile): void
    {
        if (! array_key_exists('is_super_admin', $profile) || $user->memberships()->exists()) {
            return;
        }

        $user->is_super_admin = $profile['is_super_admin'] === true;
    }

    /** Wajib Akun Pabalu: karyawan pun masuk lewat SSO (PABALU_SSO_ENFORCE, bawaan aktif). */
    public static function enforced(): bool
    {
        return self::enabled() && (bool) config('services.pabalu_sso.enforce', true);
    }

    /** Login email + password lokal: hanya bila SSO tidak diwajibkan, atau untuk super admin (akses darurat). */
    public static function passwordLoginAllowed(User $user): bool
    {
        return ! self::enforced() || $user->isSuperAdmin();
    }

    public const PASSWORD_LOGIN_MESSAGE = 'Akun ini masuk lewat Akun Pabalu. Gunakan tombol "Masuk dengan Akun Pabalu"; belum punya? Daftar di pabalu.id memakai email ini.';

    /**
     * Ambil profil dari SSO memakai access token (dipakai aplikasi kasir yang login lewat PKCE).
     *
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function profileFromToken(string $accessToken): array
    {
        try {
            $response = Http::acceptJson()->withToken($accessToken)->timeout(10)
                ->get(rtrim((string) config('services.pabalu_sso.url'), '/').config('services.pabalu_sso.user_path'));
        } catch (Throwable) {
            throw ValidationException::withMessages(['access_token' => 'Server akun Pabalu tidak dapat dihubungi. Coba lagi.']);
        }

        if (! $response->successful()) {
            throw ValidationException::withMessages(['access_token' => 'Sesi akun Pabalu tidak valid atau sudah kedaluwarsa. Silakan masuk ulang.']);
        }

        return (array) $response->json();
    }

    /** Halaman pendaftaran akun di pabalu.id: semua akun baru dibuat di sana saat SSO aktif. */
    public static function registerUrl(): string
    {
        return rtrim((string) config('services.pabalu_sso.url'), '/').'/register';
    }

    /** Lupa kata sandi Akun Pabalu: diatur ulang di pabalu.id, berlaku untuk semua aplikasi Pabalu. */
    public static function passwordResetUrl(): string
    {
        return rtrim((string) config('services.pabalu_sso.url'), '/').'/lupa-kata-sandi';
    }

    /**
     * Halaman tambah outlet di pabalu.id (hanya jenis F&B). Setelah disimpan, pabalu.id membuka outlet itu
     * di aplikasi ini lewat SSO sehingga langsung tersinkron & aktif.
     */
    public static function outletSetupUrl(): string
    {
        return rtrim((string) config('services.pabalu_sso.url'), '/').'/dashboard/outlet/tambah?app=fnb';
    }

    /** Outlet akun ini dikelola di pabalu.id: akun tertaut Akun Pabalu → tambah outlet lewat pabalu.id. */
    public static function outletsManagedByPabalu(User $user): bool
    {
        return self::enabled() && $user->sso_id !== null;
    }

    /** URL logout SSO (opsional) agar sesi di semua aplikasi Pabalu ikut berakhir. */
    public static function logoutUrl(): ?string
    {
        $url = config('services.pabalu_sso.logout_url');

        return filled($url) ? $url.(str_contains($url, '?') ? '&' : '?').'redirect='.rawurlencode(url('/')) : null;
    }
}
