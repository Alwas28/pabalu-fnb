<?php

namespace App\Console\Commands;

use App\Support\Subscription\SubscriptionManager;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Turunkan bisnis ke paket bawaan (Free) bila masa berlaku + masa tenggang langganannya habis.
 * Dijadwalkan tiap jam (routes/console.php).
 */
#[Signature('pabalu:subscriptions-expire')]
#[Description('Turunkan langganan yang sudah habis masa berlaku & masa tenggangnya ke paket Free')]
class ExpireSubscriptions extends Command
{
    public function handle(SubscriptionManager $manager): int
    {
        $count = $manager->downgradeExpired();

        $this->info("{$count} bisnis diturunkan ke paket bawaan.");

        return self::SUCCESS;
    }
}
