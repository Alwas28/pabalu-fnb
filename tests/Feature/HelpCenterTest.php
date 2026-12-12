<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Volt\Volt;
use Tests\TestCase;

class HelpCenterTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_owner_reads_guide_topics_and_contextual_help_links(): void
    {
        $owner = User::factory()->role(UserRole::Owner)->create();

        $this->actingAs($owner)->get(route('help'))
            ->assertOk()
            ->assertSee('Mulai cepat')
            ->assertSee('Paket langganan')
            ->assertSee('Panduan');

        $this->get(route('help', 'shift'))->assertOk()->assertSee('modal awal');

        // Tombol "?" di header membuka topik halaman yang sedang dibuka.
        $this->get(route('menu.items.index'))->assertOk()->assertSee(route('help', 'menu'));
    }

    public function test_staff_only_see_topics_their_role_allows(): void
    {
        $kasir = User::factory()->role(UserRole::Kasir)->create();

        $this->actingAs($kasir)->get(route('help'))
            ->assertOk()
            ->assertSee('Kasir & transaksi')
            ->assertDontSee('Paket langganan');

        $this->get(route('help', 'langganan'))->assertNotFound();
        $this->get(route('help', 'tidak-ada'))->assertNotFound();
    }

    public function test_topic_outside_the_plan_names_the_plan_that_unlocks_it(): void
    {
        $business = Business::factory()->onPlan('free')->hasOutlets(1)->create();
        $owner = User::factory()->role(UserRole::Owner, $business)->create();

        $this->actingAs($owner)->get(route('help', 'resep'))
            ->assertOk()
            ->assertSee('Tersedia mulai paket Business');
    }

    public function test_search_finds_topics_by_keyword(): void
    {
        $owner = User::factory()->role(UserRole::Owner)->create();

        $results = Volt::actingAs($owner)->test('pages.help.index')
            ->set('search', 'split payment')
            ->assertSee('Hasil pencarian')
            ->instance()->results;

        $this->assertSame('kasir', $results[0]['slug']);
        $this->assertNotContains('stok', array_column($results, 'slug'));
    }

    public function test_assistant_answers_with_claude_using_guide_and_business_context(): void
    {
        config(['services.anthropic.api_key' => 'sk-test', 'services.anthropic.model' => 'claude-opus-5-5', 'services.openrouter.api_key' => null]);
        Http::preventStrayRequests();
        Http::fake(['api.anthropic.com/v1/messages' => Http::response([
            'content' => [['type' => 'thinking', 'thinking' => ''], ['type' => 'text', 'text' => 'Buka **Shift Kasir** lalu isi modal awal.']],
            'stop_reason' => 'end_turn',
        ])]);
        $owner = User::factory()->role(UserRole::Owner)->create();

        Volt::actingAs($owner)->test('help.assistant')
            ->set('question', 'Bagaimana cara membuka shift?')
            ->call('send')
            ->assertSet('question', '')
            ->assertSee('Shift Kasir', escape: false);

        Http::assertSent(function (Request $request) use ($owner) {
            $system = $request['system'];

            return $request->hasHeader('x-api-key', 'sk-test')
                && $request['model'] === 'claude-opus-5-5'
                && $request['fallbacks'] === 'default'
                && $system[0]['cache_control'] === ['type' => 'ephemeral']
                && str_contains($system[0]['text'], 'modal awal')
                && str_contains($system[1]['text'], $owner->activeBusiness()->name)
                && collect($request['messages'])->last() === ['role' => 'user', 'content' => 'Bagaimana cara membuka shift?'];
        });
        $this->assertCount(2, session('help_assistant.messages'));
    }

    public function test_assistant_uses_openrouter_when_selected(): void
    {
        config(['services.help_assistant.provider' => 'openrouter', 'services.anthropic.api_key' => 'sk-test', 'services.openrouter.api_key' => 'or-test', 'services.openrouter.model' => 'anthropic/claude-opus-5.5']);
        Http::preventStrayRequests();
        Http::fake(['openrouter.ai/api/v1/chat/completions' => Http::response(['choices' => [['message' => ['content' => 'Atur pajak di pengaturan outlet.']]]])]);
        $owner = User::factory()->role(UserRole::Owner)->create();

        Volt::actingAs($owner)->test('help.assistant')
            ->call('ask', 'Cara mengatur pajak?')
            ->assertSee('Atur pajak di pengaturan outlet.');

        Http::assertSent(fn (Request $request) => $request->hasHeader('Authorization', 'Bearer or-test')
            && $request['model'] === 'anthropic/claude-opus-5.5'
            && $request['messages'][0]['role'] === 'system');
    }

    public function test_assistant_without_api_key_answers_from_the_guide(): void
    {
        config(['services.anthropic.api_key' => null, 'services.openrouter.api_key' => null]);
        Http::preventStrayRequests();
        $owner = User::factory()->role(UserRole::Owner)->create();

        Volt::actingAs($owner)->test('help.assistant')
            ->call('ask', 'cara stok opname')
            ->assertSee('Stok bahan &amp; stok opname', escape: false)
            ->assertSee(route('help', 'stok', absolute: false));

        Http::assertNothingSent();
    }

    public function test_assistant_reports_daily_limit_and_provider_failures(): void
    {
        config(['services.anthropic.api_key' => 'sk-test', 'services.help_assistant.daily_limit' => 1]);
        Http::preventStrayRequests();
        Http::fake(['api.anthropic.com/v1/messages' => Http::response(['error' => ['type' => 'invalid_request_error']], 400)]);
        $owner = User::factory()->role(UserRole::Owner)->create();

        Volt::actingAs($owner)->test('help.assistant')
            ->call('ask', 'Pertanyaan pertama')
            ->assertSee('Asisten sedang tidak bisa dihubungi')
            ->call('ask', 'Pertanyaan kedua')
            ->assertSee('Batas 1 pertanyaan hari ini sudah tercapai');

        Http::assertSentCount(1);
    }

    public function test_assistant_is_only_for_owners(): void
    {
        $kasir = User::factory()->role(UserRole::Kasir)->create();

        $this->actingAs($kasir)->get(route('orders.index'))->assertOk()->assertDontSee('Asisten Pabalu');

        Volt::actingAs($kasir)->test('help.assistant')
            ->set('question', 'Halo')
            ->call('send')
            ->assertForbidden();
    }

    public function test_assistant_rejects_empty_questions(): void
    {
        $owner = User::factory()->role(UserRole::Owner)->create();

        Volt::actingAs($owner)->test('help.assistant')
            ->call('send')
            ->assertHasErrors(['question' => 'required']);
    }
}
