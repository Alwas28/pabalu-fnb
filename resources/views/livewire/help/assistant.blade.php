<?php

use App\Support\Help\HelpAssistant;
use App\Support\Help\HelpAssistantException;
use Illuminate\Support\Str;
use Livewire\Volt\Component;

/**
 * Chatbot bantuan untuk owner (tombol melayang di kanan bawah).
 * Percakapan disimpan di sesi agar tetap ada saat berpindah halaman.
 */
new class extends Component
{
    private const SESSION_KEY = 'help_assistant.messages';

    /** @var list<array{role: string, content: string, error?: bool}> */
    public array $messages = [];

    public string $question = '';

    public function mount(): void
    {
        $this->messages = session(self::SESSION_KEY, []);
    }

    public function send(HelpAssistant $assistant): void
    {
        abort_unless(HelpAssistant::availableFor(auth()->user()), 403);

        $this->validate(['question' => ['required', 'string', 'max:'.HelpAssistant::MAX_QUESTION_LENGTH]], [
            'question.required' => 'Tulis pertanyaan Anda dulu.',
            'question.max' => 'Pertanyaan terlalu panjang (maksimal '.HelpAssistant::MAX_QUESTION_LENGTH.' karakter).',
        ]);

        $question = trim($this->question);
        $history = array_values(array_filter($this->messages, fn (array $m) => empty($m['error'])));

        try {
            $answer = ['role' => 'assistant', 'content' => $assistant->ask(auth()->user(), $history, $question)];
        } catch (HelpAssistantException $e) {
            $answer = ['role' => 'assistant', 'content' => $e->getMessage(), 'error' => true];
        }

        $this->messages = array_slice([...$this->messages, ['role' => 'user', 'content' => $question], $answer], -30);
        $this->question = '';
        session([self::SESSION_KEY => $this->messages]);
    }

    public function ask(string $question): void
    {
        $this->question = Str::limit($question, HelpAssistant::MAX_QUESTION_LENGTH, '');
        $this->send(app(HelpAssistant::class));
    }

    public function clear(): void
    {
        $this->messages = [];
        session()->forget(self::SESSION_KEY);
    }

    public function formatMessage(string $content): string
    {
        return Str::markdown($content, ['html_input' => 'strip', 'allow_unsafe_links' => false]);
    }
}; ?>

<div x-data="{ open: false, pending: '' }"
     x-init="try { open = sessionStorage.getItem('pb-help-open') === '1' } catch (e) {}
             $watch('open', v => { try { sessionStorage.setItem('pb-help-open', v ? '1' : '0') } catch (e) {} ; if (v) $nextTick(() => { $refs.input?.focus(); $refs.log && ($refs.log.scrollTop = $refs.log.scrollHeight) }) })"
     x-on:help-assistant-open.window="open = true"
     x-on:keydown.escape.window="open = false"
     class="fixed bottom-4 right-4 z-40 flex flex-col items-end gap-3 print:hidden">

    {{-- Panel chat --}}
    <div x-cloak x-show="open" x-transition.origin.bottom.right
         class="card shadow-2xl flex flex-col w-[calc(100vw-2rem)] sm:w-[380px] h-[min(560px,calc(100vh-7rem))] overflow-hidden"
         role="dialog" aria-label="Asisten Pabalu">
        <div class="flex items-center gap-3 px-4 py-3 border-b border-pb-border">
            <span class="grid h-9 w-9 place-items-center rounded-xl a-grad text-white"><i class="fa-solid fa-robot"></i></span>
            <div class="flex-1 min-w-0">
                <div class="font-display font-bold text-pb-text text-[14px]">Asisten Pabalu</div>
                <div class="text-[11px] text-pb-muted truncate">Tanya cara memakai fitur aplikasi</div>
            </div>
            @if ($messages !== [])
                <button type="button" wire:click="clear" class="icon-btn !h-8 !w-8" title="Mulai percakapan baru" aria-label="Mulai percakapan baru">
                    <i class="fa-solid fa-rotate-left text-[12px]"></i>
                </button>
            @endif
            <button type="button" x-on:click="open = false" class="icon-btn !h-8 !w-8" aria-label="Tutup asisten">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <div x-ref="log" class="flex-1 overflow-y-auto px-4 py-3 flex flex-col gap-3"
             x-init="new MutationObserver(() => $el.scrollTop = $el.scrollHeight).observe($el, { childList: true, subtree: true })">
            @if ($messages === [])
                <div class="text-[13px] text-pb-sub">
                    <p>Halo! Saya bisa membantu Anda memakai Pabalu F&B, misalnya mengatur outlet, menu, stok, atau laporan. Mau tanya apa?</p>
                    <div class="flex flex-col gap-1.5 mt-3">
                        @foreach (['Bagaimana cara membuka dan menutup shift?', 'Cara mengatur pajak dan service charge', 'Kenapa pilihan meja tidak muncul di kasir?', 'Cara menambah karyawan kasir'] as $suggestion)
                            <button type="button" wire:click="ask(@js($suggestion))" x-on:click="pending = @js($suggestion)"
                                    class="text-left rounded-lg border border-pb-border px-3 py-2 text-[12.5px] hover:bg-pb-surface2">
                                {{ $suggestion }}
                            </button>
                        @endforeach
                    </div>
                </div>
            @endif

            @foreach ($messages as $i => $message)
                @if ($message['role'] === 'user')
                    <div wire:key="msg-{{ $i }}" class="self-end max-w-[85%] rounded-2xl rounded-br-md a-bg text-white px-3.5 py-2 text-[13px] whitespace-pre-line">{{ $message['content'] }}</div>
                @else
                    <div wire:key="msg-{{ $i }}" @class(['self-start max-w-[92%] rounded-2xl rounded-bl-md px-3.5 py-2.5 help-chat-msg help-content',
                                                         'bg-pb-surface2' => empty($message['error']),
                                                         'border border-pb-border text-pb-muted' => ! empty($message['error'])])>
                        {!! $this->formatMessage($message['content']) !!}
                    </div>
                @endif
            @endforeach

            <div wire:loading.flex wire:target="send, ask" class="flex-col gap-3">
                <div x-show="pending" x-text="pending" class="self-end max-w-[85%] rounded-2xl rounded-br-md a-bg text-white px-3.5 py-2 text-[13px] whitespace-pre-line"></div>
                <div class="self-start rounded-2xl rounded-bl-md bg-pb-surface2 px-3.5 py-2.5 text-[13px] text-pb-muted">
                    <i class="fa-solid fa-ellipsis fa-fade"></i> Sedang menyiapkan jawaban…
                </div>
            </div>
        </div>

        <form wire:submit="send" x-on:submit="pending = $wire.question" class="border-t border-pb-border p-3">
            <div class="flex items-end gap-2">
                <textarea x-ref="input" wire:model="question" rows="1" maxlength="{{ HelpAssistant::MAX_QUESTION_LENGTH }}"
                          placeholder="Tulis pertanyaan…" aria-label="Pertanyaan untuk asisten"
                          x-on:keydown.enter="if (! $event.shiftKey) { $event.preventDefault(); $el.form.requestSubmit() }"
                          class="f-input !py-2 resize-none max-h-28 flex-1"></textarea>
                <button type="submit" class="btn btn-primary !px-3 !py-2" wire:loading.attr="disabled" wire:target="send, ask" aria-label="Kirim">
                    <i class="fa-solid fa-paper-plane"></i>
                </button>
            </div>
            <x-input-error :messages="$errors->get('question')" class="mt-1.5" />
            <p class="text-[10.5px] text-pb-muted mt-1.5">
                {{ HelpAssistant::provider() ? 'Jawaban dibuat AI dan bisa keliru.' : 'Jawaban diambil dari topik panduan.' }}
                Cek juga <a href="{{ route('help') }}" wire:navigate class="link">Panduan</a>.
            </p>
        </form>
    </div>

    {{-- Tombol buka/tutup --}}
    <button type="button" x-on:click="open = ! open"
            class="grid h-[52px] w-[52px] place-items-center rounded-full a-grad text-white shadow-xl hover:scale-105 transition"
            :aria-label="open ? 'Tutup asisten' : 'Buka Asisten Pabalu'" title="Asisten Pabalu">
        <i class="fa-solid text-lg" :class="open ? 'fa-xmark' : 'fa-comments'"></i>
    </button>
</div>
