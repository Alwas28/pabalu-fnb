<?php

namespace App\Support\Help;

use App\Enums\Feature;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Throwable;

/**
 * Asisten bantuan (chatbot) untuk owner: menjawab cara memakai fitur berdasarkan isi Panduan
 * dan kondisi bisnis owner (paket, fitur terkunci, pengaturan outlet aktif).
 *
 * Provider dipilih lewat .env (services.help_assistant.provider): Claude (Anthropic API) atau OpenRouter.
 * Tanpa kunci API, asisten menjawab dengan topik panduan yang paling cocok (pencarian kata kunci).
 */
class HelpAssistant
{
    /** Jumlah pesan terakhir yang ikut dikirim sebagai riwayat percakapan. */
    public const MAX_HISTORY = 10;

    public const MAX_QUESTION_LENGTH = 1000;

    private const ANTHROPIC_VERSION = '2023-06-01';

    /** Model yang mendukung fallback sisi server saat permintaan ditolak filter keamanan. */
    private const FALLBACK_MODELS = ['claude-opus-5-5', 'claude-opus-5', 'claude-sonnet-5-5', 'claude-fable-5-1', 'claude-fable-5-2'];

    public static function availableFor(User $user): bool
    {
        return $user->hasBusiness() && $user->currentRole() === UserRole::Owner;
    }

    /** Provider aktif: 'claude', 'openrouter', atau null (tanpa AI, jawaban dari pencarian panduan). */
    public static function provider(): ?string
    {
        $hasClaude = filled(config('services.anthropic.api_key'));
        $hasOpenRouter = filled(config('services.openrouter.api_key'));

        return match (config('services.help_assistant.provider')) {
            'claude' => $hasClaude ? 'claude' : null,
            'openrouter' => $hasOpenRouter ? 'openrouter' : null,
            default => $hasClaude ? 'claude' : ($hasOpenRouter ? 'openrouter' : null),
        };
    }

    public function remaining(User $user): int
    {
        return RateLimiter::remaining($this->limiterKey($user), $this->dailyLimit());
    }

    /**
     * Jawab pertanyaan owner (markdown).
     *
     * @param  list<array{role: string, content: string}>  $history  percakapan sebelumnya (user/assistant bergantian)
     *
     * @throws HelpAssistantException
     */
    public function ask(User $user, array $history, string $question): string
    {
        $provider = self::provider();

        if ($provider === null) {
            return $this->answerFromGuide($user, $question);
        }

        $key = $this->limiterKey($user);

        if (RateLimiter::tooManyAttempts($key, $this->dailyLimit())) {
            throw new HelpAssistantException('Batas '.$this->dailyLimit().' pertanyaan hari ini sudah tercapai. Coba lagi besok, atau cari jawabannya di menu Panduan.');
        }

        RateLimiter::hit($key, 86400);

        $messages = [...$this->cleanHistory($history), ['role' => 'user', 'content' => $question]];

        return $provider === 'claude'
            ? $this->askClaude($messages, $this->businessContext($user))
            : $this->askOpenRouter($messages, $this->businessContext($user));
    }

    /**
     * @param  list<array{role: string, content: string}>  $messages
     */
    private function askClaude(array $messages, string $context): string
    {
        $model = (string) config('services.anthropic.model');
        $payload = [
            'model' => $model,
            'max_tokens' => 4096,
            'system' => [
                // Instruksi + panduan sama untuk semua owner → di-cache; konteks bisnis setelah titik cache.
                ['type' => 'text', 'text' => $this->instructions(), 'cache_control' => ['type' => 'ephemeral']],
                ['type' => 'text', 'text' => $context],
            ],
            'messages' => $messages,
        ];
        $headers = ['anthropic-version' => self::ANTHROPIC_VERSION];

        if (filled(config('services.anthropic.effort'))) {
            $payload['output_config'] = ['effort' => config('services.anthropic.effort')];
        }

        if (in_array($model, self::FALLBACK_MODELS, true)) {
            $headers['anthropic-beta'] = 'server-side-fallback-2026-07-01';
            $payload['fallbacks'] = 'default';
        }

        $response = $this->send(
            Http::withHeaders($headers + ['x-api-key' => (string) config('services.anthropic.api_key')]),
            rtrim((string) config('services.anthropic.url'), '/').'/v1/messages',
            $payload,
            'claude',
        );

        if ($response->json('stop_reason') === 'refusal') {
            return 'Maaf, saya tidak bisa membantu pertanyaan itu. Silakan tanyakan cara memakai fitur Pabalu F&B.';
        }

        $text = collect($response->json('content', []))->where('type', 'text')->pluck('text')->implode("\n\n");

        return $this->finalize($text);
    }

    /**
     * @param  list<array{role: string, content: string}>  $messages
     */
    private function askOpenRouter(array $messages, string $context): string
    {
        $response = $this->send(
            Http::withToken((string) config('services.openrouter.api_key'))
                ->withHeaders(['HTTP-Referer' => (string) config('app.url'), 'X-Title' => 'Pabalu F&B']),
            rtrim((string) config('services.openrouter.url'), '/').'/chat/completions',
            [
                'model' => (string) config('services.openrouter.model'),
                'max_tokens' => 4096,
                'messages' => [['role' => 'system', 'content' => $this->instructions()."\n\n".$context], ...$messages],
            ],
            'openrouter',
        );

        return $this->finalize((string) $response->json('choices.0.message.content', ''));
    }

    /**
     * @param  array<string, mixed>  $payload
     *
     * @throws HelpAssistantException
     */
    private function send(PendingRequest $request, string $url, array $payload, string $provider): Response
    {
        try {
            $response = $request->acceptJson()->timeout(90)
                ->retry([1000, 3000], when: fn (Throwable $e) => $e instanceof ConnectionException
                    || ($e instanceof RequestException && in_array($e->response->status(), [429, 500, 502, 503, 529], true)), throw: false)
                ->post($url, $payload);
        } catch (Throwable $e) {
            Log::warning('Asisten bantuan: provider tidak dapat dihubungi', ['provider' => $provider, 'error' => $e->getMessage()]);

            throw new HelpAssistantException('Asisten sedang tidak bisa dihubungi. Coba lagi sebentar lagi, atau buka menu Panduan.');
        }

        if (! $response->successful()) {
            Log::warning('Asisten bantuan: permintaan gagal', ['provider' => $provider, 'status' => $response->status(), 'body' => Str::limit($response->body(), 500)]);

            throw new HelpAssistantException('Asisten sedang tidak bisa dihubungi. Coba lagi sebentar lagi, atau buka menu Panduan.');
        }

        return $response;
    }

    private function finalize(string $text): string
    {
        $text = trim($text);

        return $text !== '' ? $text : 'Maaf, saya belum bisa menjawab. Coba ulangi pertanyaan dengan kata lain, atau buka menu Panduan.';
    }

    /** Jawaban tanpa AI: topik panduan yang paling cocok. */
    private function answerFromGuide(User $user, string $question): string
    {
        $results = HelpCenter::search($user, $question, 3);

        if ($results === []) {
            return 'Saya belum menemukan panduan yang cocok. Coba kata kunci lain (mis. "shift", "diskon", "stok"), atau buka [Panduan]('.route('help', absolute: false).') untuk melihat semua topik.';
        }

        $lines = array_map(fn (array $t) => '- **['.$t['title'].']('.route('help', $t['slug'], absolute: false).')**: '.$t['summary'], $results);

        return "Panduan yang paling sesuai dengan pertanyaan Anda:\n\n".implode("\n", $lines);
    }

    /** Instruksi + seluruh isi panduan. Teks ini sama untuk semua owner agar bisa di-cache. */
    private function instructions(): string
    {
        $guide = collect(HelpCenter::all())
            ->map(fn (array $topic, string $slug) => "## {$topic['title']} (/panduan/{$slug})\n".HelpCenter::plainText($slug, withLinks: true))
            ->implode("\n\n");

        return <<<TXT
        Anda adalah Asisten Pabalu, asisten bantuan di aplikasi kasir & manajemen F&B "Pabalu F&B" (fnb.pabalu.id).
        Tugas Anda membantu pemilik usaha (owner) memakai setiap fitur aplikasi.

        Aturan:
        - Jawab dalam Bahasa Indonesia yang ramah, jelas, dan ringkas. Sapa dengan "Anda".
        - Gunakan hanya informasi dari PANDUAN dan KONTEKS BISNIS di bawah. Jangan mengarang menu, tombol, fitur, atau harga yang tidak disebut.
        - Bila jawabannya tidak ada di panduan, katakan terus terang dan sarankan menghubungi tim Pabalu.
        - Jelaskan cara melakukan sesuatu dengan langkah bernomor.
        - Tautkan topik panduan atau halaman aplikasi dengan format markdown memakai path dari panduan, mis. [Shift kasir](/panduan/shift) atau [Kasir](/pos).
        - Bila fitur yang ditanyakan terkunci di paket bisnis owner (lihat KONTEKS BISNIS), jelaskan itu dan arahkan ke [Langganan](/settings/subscription).
        - Manfaatkan KONTEKS BISNIS untuk menjelaskan kenapa sesuatu tidak muncul, mis. meja tidak tampil karena manajemen meja di outlet belum aktif.
        - Anda boleh memberi saran operasional F&B yang umum dan singkat bila berkaitan dengan fitur aplikasi.
        - Tolak dengan sopan pertanyaan di luar penggunaan aplikasi dan operasional usaha F&B.
        - Jangan meminta atau menampilkan kata sandi, kunci API, atau data pribadi.
        - Gunakan markdown sederhana: paragraf pendek, daftar, dan **tebal** seperlunya. Tanpa tabel dan tanpa judul besar.

        PANDUAN
        {$guide}
        TXT;
    }

    /** Kondisi bisnis owner saat ini, agar jawaban sesuai paket & pengaturan outletnya. */
    private function businessContext(User $user): string
    {
        $business = $user->activeBusiness();
        $ent = $business->entitlements();
        $features = collect(Feature::cases());
        $active = $features->filter(fn (Feature $f) => $business->hasFeature($f))->map->label()->join(', ') ?: '-';
        $locked = $features->reject(fn (Feature $f) => $business->hasFeature($f))->map->label()->join(', ') ?: '-';

        $lines = [
            'KONTEKS BISNIS',
            "Pengguna: {$user->name} (Owner)",
            "Bisnis: {$business->name}",
            'Paket: '.$ent->planName().($ent->endsAt() ? ', berlaku sampai '.$ent->endsAt()->translatedFormat('d M Y') : '').($ent->inGracePeriod() ? ' (masa tenggang)' : ''),
            'Outlet aktif: '.$ent->activeOutletCount().' dari '.($ent->maxOutlets() ?? 'tak terbatas'),
            'Pengguna aktif: '.$ent->activeUserCount().' dari '.($ent->maxUsers() ?? 'tak terbatas'),
            "Fitur paket yang aktif: {$active}",
            "Fitur terkunci (di luar paket): {$locked}",
        ];

        $outlet = $user->currentOutlet();

        if ($outlet !== null) {
            $onOff = fn (bool $value) => $value ? 'aktif' : 'nonaktif';
            $lines[] = "Outlet yang sedang dibuka: {$outlet->name}";
            $lines[] = '- Layanan: '.($outlet->service_types->map->label()->join(', ') ?: '-');
            $lines[] = '- Manajemen meja: '.$onOff($outlet->tables_enabled).'; dine-in bayar nanti: '.$onOff($outlet->dine_in_pay_later);
            $lines[] = '- Mode dapur: '.$outlet->kitchen_mode->label().'; potong stok dari resep: '.$onOff($outlet->recipe_stock_deduction).'; kasir offline: '.$onOff($outlet->offline_enabled);
            $lines[] = '- Pajak: '.($outlet->tax_enabled ? rtrim(rtrim((string) $outlet->tax_rate, '0'), '.').'%' : 'nonaktif').'; service charge: '.($outlet->service_charge_enabled ? rtrim(rtrim((string) $outlet->service_charge_rate, '0'), '.').'%' : 'nonaktif');
            $lines[] = '- Metode pembayaran: '.($outlet->payment_methods->map->label()->join(', ') ?: '-');
        }

        return implode("\n", $lines);
    }

    /**
     * Riwayat dari sesi: hanya peran user/assistant dengan teks, dimulai dari pesan user.
     *
     * @param  list<array{role: string, content: string}>  $history
     * @return list<array{role: string, content: string}>
     */
    private function cleanHistory(array $history): array
    {
        $clean = collect($history)
            ->filter(fn ($m) => is_array($m) && in_array($m['role'] ?? null, ['user', 'assistant'], true) && filled($m['content'] ?? null))
            ->map(fn (array $m) => ['role' => $m['role'], 'content' => Str::limit((string) $m['content'], 4000)])
            ->values();

        while ($clean->isNotEmpty() && $clean->first()['role'] !== 'user') {
            $clean->shift();
        }

        // Potong agar riwayat tetap dimulai dari pesan user setelah dibatasi MAX_HISTORY.
        $clean = $clean->slice(-self::MAX_HISTORY)->values();

        while ($clean->isNotEmpty() && $clean->first()['role'] !== 'user') {
            $clean->shift();
        }

        return $clean->all();
    }

    private function dailyLimit(): int
    {
        return max(1, (int) config('services.help_assistant.daily_limit', 30));
    }

    private function limiterKey(User $user): string
    {
        return 'help-assistant:'.$user->id;
    }
}
