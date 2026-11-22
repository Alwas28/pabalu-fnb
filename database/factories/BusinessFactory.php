<?php

namespace Database\Factories;

use App\Models\Business;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Business>
 */
class BusinessFactory extends Factory
{
    public function definition(): array
    {
        return [
            'owner_id' => User::factory(),
            'name' => fake()->company(),
            'phone' => fake()->phoneNumber(),
            'address' => fake()->address(),
        ];
    }

    /**
     * Bisnis uji memakai paket Enterprise (semua fitur, tanpa kuota) agar pengujian modul lain
     * tidak terhalang batas paket. Gunakan state onPlan() untuk menguji paket tertentu.
     */
    public function configure(): static
    {
        return $this->afterCreating(function (Business $business) {
            if ($business->subscription()->doesntExist() && ($plan = Plan::query()->where('code', 'enterprise')->first())) {
                Subscription::create(['business_id' => $business->id, 'plan_id' => $plan->id]);
            }
        });
    }

    /** Bisnis dengan paket tertentu (kode paket, mis. 'free', 'starter'). */
    public function onPlan(string $code): static
    {
        return $this->afterCreating(function (Business $business) use ($code) {
            Subscription::updateOrCreate(['business_id' => $business->id], ['plan_id' => Plan::query()->where('code', $code)->firstOrFail()->id]);
            $business->forgetEntitlements();
        });
    }
}
